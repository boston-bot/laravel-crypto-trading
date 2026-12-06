<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class MarketIngestion
{
    /** Entire bounded read validates before publishing; dry run performs no DB write. */
    public function ingest(User $actor, PredictionMarketDataProvider $provider, bool $dryRun = false): array
    {
        Gate::forUser($actor)->authorize('operate-finances');
        app(PredictionConfiguration::class)->validate();
        if (! config('prediction_markets.enabled')) {
            return ['status' => 'disabled', 'markets' => 0];
        }
        // Future adapters require their own reviewed source increment, not a config-only activation.
        if (! (($provider->identity() === 'synthetic_fixture_v1' && ($provider->capabilities()['synthetic'] ?? null) === true)
            || ($provider instanceof KalshiCpiMarketDataProvider))) {
            throw new RuntimeException('Unsupported prediction research provider.');
        }
        $started = CarbonImmutable::now('UTC');
        $runId = (string) Str::uuid();
        $configHash = hash('sha256', json_encode(config('prediction_markets'), JSON_THROW_ON_ERROR));
        $run = fn (string $status, int $count, ?string $reason) => [
            'id' => $runId, 'user_id' => $actor->id, 'provider' => $provider->identity(),
            'status' => $status, 'reason' => $reason, 'market_count' => $count,
            'config_hash' => $configHash, 'started_at' => $started->format('Y-m-d H:i:s.u'), 'finished_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u'),
        ];
        try {
            $cursor = null;
            $seenCursors = [];
            $records = [];
            $pages = 0;
            do {
                if (++$pages > config('prediction_markets.max_pages')) {
                    throw new RuntimeException('Page limit exceeded.');
                }
                $page = $provider->discoverMarkets($cursor);
                if (! array_is_list($page->markets) || count($page->markets) > config('prediction_markets.max_markets')) {
                    throw new RuntimeException('Invalid or oversized market page.');
                }
                $received = CarbonImmutable::now('UTC');
                foreach ($page->markets as $raw) {
                    if (! is_array($raw) || strlen(json_encode($raw, JSON_THROW_ON_ERROR)) > 65536) {
                        throw new RuntimeException('Invalid market record.');
                    }
                    $snapshot = MarketSnapshot::from($raw, $received);
                    $key = $snapshot->payload['external_id'];
                    if (isset($records[$key]) && $records[$key][0]->hash !== $snapshot->hash) {
                        throw new RuntimeException('Conflicting duplicate market.');
                    }
                    $records[$key] ??= [$snapshot, $received];
                    if (count($records) > config('prediction_markets.max_markets')) {
                        throw new RuntimeException('Market limit exceeded.');
                    }
                }
                $cursor = $page->nextCursor;
                if ($cursor !== null && ($cursor === '' || strlen($cursor) > 1024 || isset($seenCursors[$cursor]))) {
                    throw new RuntimeException('Invalid or repeated cursor.');
                }
                if ($cursor !== null) {
                    $seenCursors[$cursor] = true;
                }
            } while ($cursor !== null);
            if (! $dryRun) {
                DB::transaction(function () use ($records, $actor, $provider, $run, $runId): void {
                    DB::table('pm_runs')->insert($run('completed', count($records), null));
                    foreach ($records as [$snapshot, $received]) {
                        $data = $snapshot->payload;
                        $identity = ['user_id' => $actor->id, 'canonical_key' => $data['canonical_key']];
                        DB::table('pm_events')->insertOrIgnore($identity + ['category' => $data['category'], 'correlation_group' => $data['correlation_group'], 'created_at' => $received->format('Y-m-d H:i:s.u')]);
                        $event = DB::table('pm_events')->where($identity)->first();
                        if (! $event || $event->category !== $data['category'] || $event->correlation_group !== $data['correlation_group']) {
                            throw new RuntimeException('Event identity changed.');
                        }
                        $identity = ['user_id' => $actor->id, 'provider' => $provider->identity(), 'external_id' => $data['external_id']];
                        DB::table('pm_markets')->insertOrIgnore($identity + ['event_id' => $event->id, 'created_at' => $received->format('Y-m-d H:i:s.u')]);
                        $market = DB::table('pm_markets')->where($identity)->first();
                        if (! $market || $market->event_id !== $event->id) {
                            throw new RuntimeException('Market event identity changed.');
                        }
                        DB::table('pm_snapshots')->insertOrIgnore([
                            'market_id' => $market->id, 'run_id' => $runId, 'source_hash' => $snapshot->hash,
                            'rules_hash' => hash('sha256', json_encode($data['rules'], JSON_THROW_ON_ERROR)),
                            'payload' => json_encode($data, JSON_THROW_ON_ERROR),
                            'source_at' => $snapshot->sourceAt->format('Y-m-d H:i:s.u'), 'retrieved_at' => $received->format('Y-m-d H:i:s.u'),
                        ]);
                    }
                });
            }

            return ['status' => $dryRun ? 'dry_run' : 'completed', 'markets' => count($records), 'synthetic' => $provider->capabilities()['synthetic']];
        } catch (Throwable) {
            if (! $dryRun) {
                // Never persist provider exception text: it may contain secrets or hostile content.
                DB::table('pm_runs')->insert($run('failed', 0, 'INGESTION_REJECTED'));
            }
            throw new RuntimeException('Prediction ingestion rejected; no partial market revision published.');
        }
    }
}
