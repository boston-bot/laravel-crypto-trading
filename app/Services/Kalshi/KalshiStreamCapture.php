<?php

declare(strict_types=1);

namespace App\Services\Kalshi;

use App\Models\Kalshi\KalshiConnection;
use App\Models\User;
use App\Services\PredictionMarkets\MarketSnapshot;
use App\Services\PredictionMarkets\PredictionConfiguration;
use App\Services\PredictionMarkets\ResearchReadJournal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Private native data evidence only. No scheduler, order tools, stateful strategy or fill consumer. */
final class KalshiStreamCapture
{
    public const VERSION = 'kalshi_cpi_native_stream_v1';

    public function capture(User $actor, int $connectionId, string $requestId, array $snapshotIds, bool $dryRun = false): array
    {
        app(ResearchReadJournal::class)->authorize($actor);
        app(PredictionConfiguration::class)->validate();
        foreach (['account_reads_enabled', 'market_stream_reads_enabled'] as $key) {
            if (! is_bool(config('kalshi.'.$key))) {
                throw new RuntimeException('Invalid native stream flag.');
            }
        }
        $skew = config('kalshi.market_stream_clock_skew_ms');
        if (! is_int($skew) || $skew < 0 || $skew > 250) {
            throw new RuntimeException('Invalid native stream clock bound.');
        }
        if (! $this->enabled()) {
            return ['status' => 'disabled'];
        }
        if (! Str::isUuid($requestId) || $connectionId < 1 || ! array_is_list($snapshotIds) || $snapshotIds === []
            || count($snapshotIds) > min(75, config('prediction_markets.max_markets'))) {
            throw new RuntimeException('Explicit bounded stream identities required.');
        }
        foreach ($snapshotIds as $id) {
            if (! is_int($id) || $id < 1) {
                throw new RuntimeException('Invalid stream snapshot identity.');
            }
        }
        if (count(array_unique($snapshotIds)) !== count($snapshotIds)) {
            throw new RuntimeException('Repeated stream snapshot identity.');
        }
        $requestId = strtolower($requestId);
        sort($snapshotIds, SORT_NUMERIC);
        $records = DB::table('pm_snapshots as s')->join('pm_markets as m', 'm.id', '=', 's.market_id')
            ->where('m.user_id', $actor->id)->where('m.provider', 'kalshi_public_cpi_v1')->whereIn('s.id', $snapshotIds)
            ->select('s.*', 'm.external_id')->orderBy('s.id')->get();
        if ($records->count() !== count($snapshotIds) || $records->pluck('market_id')->unique()->count() !== count($snapshotIds)) {
            throw new RuntimeException('Owned distinct production CPI snapshots required.');
        }
        $ticks = [];
        foreach ($records as $record) {
            $snapshot = MarketSnapshot::from(json_decode($record->payload, true, 32, JSON_THROW_ON_ERROR), CarbonImmutable::parse($record->retrieved_at));
            if ($record->external_id !== $snapshot->payload['external_id'] || ! hash_equals($record->source_hash, $snapshot->hash)
                || ! hash_equals($record->rules_hash, hash('sha256', json_encode($snapshot->payload['rules'], JSON_THROW_ON_ERROR)))
                || ($snapshot->payload['provenance']['source_market']['exchange_index'] ?? null) !== '0'
                || CarbonImmutable::parse($record->retrieved_at)->isFuture()) {
                throw new RuntimeException('Invalid stream input provenance.');
            }
            $ticks[$record->external_id] = $snapshot->payload['tick_size'];
        }
        $book = new KalshiStreamBook($ticks, min(60, config('prediction_markets.quote_max_age_seconds')), $skew);
        $inputs = ['version' => self::VERSION, 'connection_id' => $connectionId, 'environment' => 'production',
            'binding_basis' => 'native_key_not_canonical_broker_identity', 'snapshots' => $records->map(fn ($r) => [
                'id' => $r->id, 'ticker' => $r->external_id, 'source_hash' => $r->source_hash, 'rules_hash' => $r->rules_hash,
            ])->all(), 'transport_mode' => 'real_time_no_conflation', 'clock_skew_allowance_ms' => $skew,
            'quote_max_age_seconds' => min(60, config('prediction_markets.quote_max_age_seconds'))];
        $fingerprint = hash('sha256', json_encode($inputs, JSON_THROW_ON_ERROR));
        [$connection, $request, $existing] = DB::transaction(function () use ($actor, $connectionId, $requestId, $inputs, $fingerprint, $dryRun): array {
            $connection = $this->connection($actor, $connectionId);
            if ($prior = DB::table('kalshi_stream_requests')->where('request_id', $requestId)->first()) {
                if ($prior->user_id !== $actor->id || $prior->connection_id !== $connectionId || ! hash_equals($prior->fingerprint, $fingerprint)) {
                    throw new RuntimeException('Stream request changed or unavailable.');
                }

                return [$connection, $prior, true];
            }
            $active = DB::table('kalshi_stream_requests')->where('connection_id', $connectionId)
                ->where('created_at', '>', CarbonImmutable::now('UTC')->subMinute()->format('Y-m-d H:i:s.u'))
                ->whereNotIn('id', DB::table('kalshi_stream_results')->select('request_id'))->exists();
            if ($active) {
                throw new RuntimeException('A native stream capture is pending.');
            }
            if ($dryRun) {
                return [$connection, null, false];
            }
            $id = DB::table('kalshi_stream_requests')->insertGetId(['connection_id' => $connectionId, 'user_id' => $actor->id,
                'request_id' => $requestId, 'fingerprint' => $fingerprint, 'inputs' => Crypt::encryptString(json_encode($inputs, JSON_THROW_ON_ERROR)),
                'created_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u')]);

            return [$connection, DB::table('kalshi_stream_requests')->where('id', $id)->sole(), false];
        });
        if ($existing) {
            return $this->report($actor, $connectionId, $requestId);
        }
        $payload = null;
        $error = null;
        try {
            $credentials = $connection->credentials;
            $headers = app(KalshiSigner::class)->websocketHeaders($credentials['key_id'], $credentials['pem'], CarbonImmutable::now('UTC')->format('Uv'));
            app(KalshiStreamClient::class)->capture($connection->environment, $headers, array_keys($ticks),
                fn (string $raw, CarbonImmutable $received) => $book->accept($raw, $received));
            unset($credentials, $headers);
            $payload = $book->result() + ['version' => self::VERSION, 'inputs' => $inputs,
                'completed_at' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.u\Z')];
            DB::transaction(function () use ($actor, $connection, $request, $payload, $dryRun): void {
                $current = $this->connection($actor, $connection->id);
                if (! hash_equals($connection->scope, $current->scope)
                    || $connection->getRawOriginal('credentials') !== $current->getRawOriginal('credentials')) {
                    throw new RuntimeException('Native binding changed.');
                }
                if (! $dryRun) {
                    DB::table('kalshi_stream_results')->insert(['request_id' => $request->id, 'status' => 'complete',
                        'payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
                        'fingerprint' => hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)),
                        'recorded_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u')]);
                }
            });
        } catch (Throwable) {
            // Keep no partial source records, private annotations, credentials or upstream diagnostics on failure.
            $payload = null;
            $error = 'KALSHI_STREAM_CAPTURE_UNAVAILABLE';
            if (! $dryRun) {
                DB::table('kalshi_stream_results')->insert(['request_id' => $request->id, 'status' => 'unavailable',
                    'error_code' => $error, 'recorded_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u')]);
            }
        }

        return ['status' => $error !== null ? 'unavailable' : ($dryRun ? 'dry_run' : 'complete'), 'error_code' => $error, 'capture' => $payload];
    }

    /** Historical review stays available after read flags are off or credentials are locally disconnected. */
    public function report(User $actor, int $connectionId, string $requestId): array
    {
        app(ResearchReadJournal::class)->authorize($actor);
        if (! Str::isUuid($requestId)) {
            throw new RuntimeException('Explicit stream request required.');
        }
        KalshiConnection::whereKey($connectionId)->where('user_id', $actor->id)->firstOrFail();
        $request = DB::table('kalshi_stream_requests')->where('connection_id', $connectionId)->where('user_id', $actor->id)
            ->where('request_id', strtolower($requestId))->sole();
        $result = DB::table('kalshi_stream_results')->where('request_id', $request->id)->first();
        if (! $result) {
            return ['status' => 'pending_or_interrupted', 'capture' => null];
        }
        $plain = $result->payload === null ? null : Crypt::decryptString($result->payload);
        if ($plain !== null && ! hash_equals($result->fingerprint, hash('sha256', $plain))) {
            throw new RuntimeException('Stored stream evidence fingerprint differs.');
        }
        $payload = $plain === null ? null : json_decode($plain, true, 32, JSON_THROW_ON_ERROR);
        if ($payload !== null && ! hash_equals($request->fingerprint, hash('sha256', json_encode($payload['inputs'] ?? [], JSON_THROW_ON_ERROR)))) {
            throw new RuntimeException('Stored stream input binding differs.');
        }

        return ['status' => $result->status, 'error_code' => $result->error_code, 'capture' => $payload];
    }

    private function enabled(): bool
    {
        return app(ResearchReadJournal::class)->enabled() && config('kalshi.account_reads_enabled') === true
            && config('kalshi.market_stream_reads_enabled') === true;
    }

    private function connection(User $actor, int $id): KalshiConnection
    {
        app(ResearchReadJournal::class)->authorize($actor, true);
        if (! $this->enabled()) {
            throw new RuntimeException('Native stream disabled.');
        }
        $connection = KalshiConnection::whereKey($id)->where('user_id', $actor->id)->lockForUpdate()->firstOrFail();
        // Existing market snapshots are public production data; demo equivalence is not inferred.
        if ($connection->state !== 'bound' || $connection->environment !== 'production' || $connection->getRawOriginal('credentials') === null) {
            throw new RuntimeException('Owned production native binding required.');
        }

        return $connection;
    }
}
