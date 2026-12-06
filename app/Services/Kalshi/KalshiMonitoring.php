<?php

declare(strict_types=1);

namespace App\Services\Kalshi;

use App\Models\Kalshi\KalshiConnection;
use App\Models\Kalshi\KalshiSyncResult;
use App\Models\User;
use App\Support\Mcp\Decimal;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/** Account-scoped encrypted monitoring. No strategy, trading permission, scheduler or order gateway. */
final class KalshiMonitoring
{
    public function bind(User $actor, string $environment, #[SensitiveParameter] string $keyId, #[SensitiveParameter] string $pem): KalshiConnection
    {
        $this->authorize($actor, true);
        abort_unless(in_array($environment, ['demo', 'production'], true), 422);
        // Signing validates credentials before constructing their identity. Successful balance read proves this key, not a canonical broker user ID.
        app(KalshiSigner::class)->headers($keyId, $pem, CarbonImmutable::now('UTC')->format('Uv'));
        $scope = hash_hmac('sha256', 'kalshi:'.$environment.':primary:exchange0:'.$keyId, (string) config('app.key'));

        return DB::transaction(function () use ($actor, $environment, $keyId, $pem, $scope) {
            User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $this->authorize($actor, true);
            if ($prior = KalshiConnection::where('scope', $scope)->first()) {
                abort_unless($prior->user_id === $actor->id && $prior->state === 'bound', 409, 'Binding unavailable.');

                return $prior;
            }
            app(KalshiAccountRead::class)->balance($environment, $keyId, $pem);

            return KalshiConnection::create(['user_id' => $actor->id, 'environment' => $environment, 'scope' => $scope,
                'state' => 'bound', 'credentials' => ['key_id' => $keyId, 'pem' => $pem], 'created_at' => now()]);
        });
    }

    public function sync(User $actor, int $connectionId, string $request): array
    {
        abort_unless(Str::isUuid($request), 422);
        [$c, $run, $existing] = DB::transaction(function () use ($actor, $connectionId, $request) {
            $c = $this->connection($actor, $connectionId, true);
            abort_unless($c->state === 'bound' && $c->credentials, 409, 'Connection disconnected.');
            $prior = DB::table('kalshi_sync_runs')->where('request_id', $request)->first();
            if ($prior) {
                abort_unless($prior->connection_id === $c->id, 409, 'Request belongs to a different connection.');

                return [$c, $prior, true];
            }
            $active = DB::table('kalshi_sync_runs')->where('connection_id', $c->id)
                ->where('started_at', '>', CarbonImmutable::now('UTC')->subMinutes(2))
                ->whereNotIn('id', DB::table('kalshi_sync_results')->select('run_id'))->exists();
            abort_if($active, 409, 'A bounded read is already in progress.');
            $id = DB::table('kalshi_sync_runs')->insertGetId(['connection_id' => $c->id, 'request_id' => $request, 'started_at' => now()]);

            return [$c, DB::table('kalshi_sync_runs')->find($id), false];
        });
        if ($existing) {
            return $this->report($actor, $c->id);
        }
        try {
            $credentials = $c->credentials;
            $payload = app(KalshiPortfolio::class)->collect($c->environment, $credentials['key_id'], $credentials['pem']);
            DB::transaction(function () use ($actor, $c, $run, $payload) {
                $current = $this->connection($actor, $c->id, true);
                abort_unless($current->state === 'bound' && hash_equals($current->scope, $c->scope), 409, 'Binding changed.');
                $identity = $payload['history']['broker_user_id_observed'] ?? $payload['broker_user_id_observed'];
                if ($identity !== null) {
                    if ($current->broker_user_id !== null && ! hash_equals($current->broker_user_id, $identity)) {
                        throw new RuntimeException('KALSHI_ACCOUNT_IDENTITY_CONFLICT');
                    }
                    if ($current->broker_user_id === null) {
                        $current->update(['broker_user_id' => $identity]);
                    }
                }
                foreach (($payload['history']['fills'] ?? $payload['data']['fills']) as $fill) {
                    // Only immutable economic identity is compared: source-time enrichment may arrive later.
                    $economic = $fill;
                    unset($economic['source_at']);
                    foreach ($economic as $field => $value) {
                        if (str_ends_with($field, '_fp') || str_ends_with($field, '_dollars') || $field === 'fee_cost') {
                            $economic[$field] = (string) BigDecimal::of($value)->stripTrailingZeros();
                        }
                    }
                    $fingerprint = hash('sha256', json_encode($economic, JSON_THROW_ON_ERROR));
                    $idHash = hash_hmac('sha256', $fill['fill_id'], $c->scope);
                    $prior = DB::table('kalshi_fill_evidence')->where('connection_id', $c->id)->where('identity_hash', $idHash)->first();
                    if ($prior && ! hash_equals($prior->fingerprint, $fingerprint)) {
                        throw new RuntimeException('KALSHI_FILL_EVIDENCE_CONFLICT');
                    }
                    if (! $prior) {
                        DB::table('kalshi_fill_evidence')->insert(['connection_id' => $c->id, 'first_run_id' => $run->id,
                            'identity_hash' => $idHash, 'fingerprint' => $fingerprint, 'payload' => Crypt::encryptString(json_encode($fill, JSON_THROW_ON_ERROR))]);
                    }
                }
                KalshiSyncResult::create(['run_id' => $run->id, 'status' => 'complete', 'payload' => $payload,
                    'fingerprint' => hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)), 'recorded_at' => now()]);
            });
        } catch (Throwable $e) {
            // Exception messages from transport, database or decryption must not reach logs/results.
            $code = in_array($e->getMessage(), ['KALSHI_ACCESS_DENIED', 'KALSHI_RATE_LIMITED', 'KALSHI_REPEATED_CURSOR',
                'KALSHI_PAGINATION_BOUND_EXCEEDED', 'KALSHI_FILL_EVIDENCE_CONFLICT', 'KALSHI_ACCOUNT_IDENTITY_CONFLICT',
                'KALSHI_BALANCE_CHANGED_DURING_COLLECTION', 'KALSHI_HISTORY_OVERLAP_CONFLICT', 'KALSHI_ARCHIVE_CUTOFF_CHANGED'], true) ? $e->getMessage() : 'KALSHI_SYNC_UNAVAILABLE';
            KalshiSyncResult::create(['run_id' => $run->id, 'status' => 'unavailable', 'error_code' => $code, 'recorded_at' => now()]);
        }

        return $this->report($actor, $c->id);
    }

    public function disconnect(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id) {
            $c = $this->connection($actor, $id, false);
            $c->update(['state' => 'disconnected', 'credentials' => null]);
        });
    }

    public function report(User $actor, int $id): array
    {
        $c = $this->connection($actor, $id, false);
        $latest = DB::table('kalshi_sync_runs')->where('connection_id', $id)->orderByDesc('id')->first();
        $result = $latest ? KalshiSyncResult::where('run_id', $latest->id)->first() : null;
        $successes = KalshiSyncResult::where('status', 'complete')->whereIn('run_id', DB::table('kalshi_sync_runs')->where('connection_id', $id)->select('id'))
            ->orderByDesc('run_id')->limit(2)->get();
        $valid = $successes->first();
        $age = $valid ? CarbonImmutable::parse($valid->payload['completed_at'])->diffInSeconds(CarbonImmutable::now('UTC'), false) : null;
        $fresh = $c->state === 'bound' && $result?->status === 'complete' && $age !== null && $age >= 0 && $age <= 300;
        $changes = [];
        if ($successes->count() === 2) {
            $old = array_column($successes[1]->payload['data']['positions'], null, 'ticker');
            $new = array_column($valid->payload['data']['positions'], null, 'ticker');
            foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $ticker) {
                $before = $old[$ticker]['position_fp'] ?? '0';
                $after = $new[$ticker]['position_fp'] ?? '0';
                if (Decimal::from($before)->compareTo(Decimal::from($after)) !== 0) {
                    $changes[] = ['ticker' => $ticker, 'before' => $before, 'after' => $after, 'meaning' => 'broker_observation_change_not_app_fill'];
                }
            }
        }

        $decisions = DB::table('kalshi_decision_records')->where('connection_id', $id)->orderByDesc('id')->limit(20)->get()
            ->map(fn ($row) => ['id' => $row->id, 'payload' => json_decode(Crypt::decryptString($row->payload), true, 32, JSON_THROW_ON_ERROR),
                'occurred_at' => $row->occurred_at, 'recorded_at' => $row->recorded_at])->all();

        return ['connection_id' => $id, 'environment' => $c->environment, 'state' => $c->state,
            'binding_basis' => 'authenticated_api_key_primary_event0_not_canonical_account_id',
            'broker_user_identity_observed' => $c->broker_user_id !== null, 'latest_run_id' => $latest?->id,
            'latest_status' => $result?->status ?? ($latest ? 'in_progress_or_interrupted' : 'never_synced'),
            'error_code' => $result?->error_code, 'fresh' => $fresh, 'snapshot' => $valid?->payload,
            'prepared_policy' => app(KalshiPolicy::class)->latest($actor, $id), 'decision_history' => $decisions, 'position_changes' => $changes, 'automated_trading_enabled' => false, 'execution_eligible' => false];
    }

    private function authorize(User $actor, bool $reads): void
    {
        $fresh = User::findOrFail($actor->id);
        Gate::forUser($fresh)->authorize('operate-finances');
        if ($reads && config('kalshi.account_reads_enabled') !== true) {
            throw new RuntimeException('KALSHI_ACCOUNT_READS_DISABLED');
        }
    }

    private function connection(User $actor, int $id, bool $reads): KalshiConnection
    {
        $this->authorize($actor, $reads);

        return KalshiConnection::whereKey($id)->where('user_id', $actor->id)->lockForUpdate()->firstOrFail();
    }
}
