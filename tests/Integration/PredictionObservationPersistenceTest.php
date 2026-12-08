<?php

namespace Tests\Integration;

use App\Models\User;
use App\Services\PredictionMarkets\KalshiCpiMarketDataProvider;
use App\Services\PredictionMarkets\MarketIngestion;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\KalshiMarketDataFixture as Fixture;
use Tests\TestCase;

class PredictionObservationPersistenceTest extends TestCase
{
    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql_test') {
            $this->markTestSkipped('Dedicated PostgreSQL fixture required.');
        }
        parent::setUp();
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
    }

    public function test_concurrent_observations_claim_once_and_preserve_immutable_history(): void
    {
        CarbonImmutable::setTestNow('2026-12-06T18:00:10.123456Z');
        $actor = User::factory()->create();
        $workers = [];
        try {
            config(['prediction_markets.enabled' => true, 'mcp.operator_emails' => [$actor->email]]);
            Http::fake(['external-api.kalshi.com/trade-api/v2/markets?*' => Http::response(['markets' => [Fixture::market()], 'cursor' => ''])]);
            app(MarketIngestion::class)->ingest($actor, app(KalshiCpiMarketDataProvider::class));
            $snapshot = DB::table('pm_snapshots as s')->join('pm_markets as m', 'm.id', '=', 's.market_id')->where('m.user_id', $actor->id)->value('s.id');
            $request = (string) Str::uuid();
            for ($i = 0; $i < 3; $i++) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/prediction-observation-worker.php'), (string) $actor->id, $request, (string) $snapshot], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test',
                    'DB_URL' => '', 'LOG_CHANNEL' => 'null', 'PREDICTION_MARKETS_PAPER_ENABLED' => '(false)',
                ]);
                $worker->setTimeout(20);
                $worker->start();
                $workers[] = $worker;
            }
            $calls = 0;
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                $result = json_decode($worker->getOutput(), true);
                $this->assertContains($result['status'], ['completed', 'pending_or_interrupted']);
                $calls += $result['http_calls'];
            }
            $this->assertSame(2, $calls);
            $this->assertSame(1, DB::table('pm_data_requests')->where('user_id', $actor->id)->count());
            $read = DB::table('pm_data_requests')->where('user_id', $actor->id)->sole();
            $result = DB::table('pm_data_results')->where('request_id', $read->id)->sole();
            $this->assertSame('completed', $result->status);
            $this->assertSame(hash('sha256', $result->payload), $result->fingerprint);
            $this->assertSame('2026-12-06T18:00:10.123456Z', json_decode($result->payload, true)['provenance']['books']['retrieved_at']);
            $costRequest = (string) Str::uuid();
            $costWorkers = [];
            for ($i = 0; $i < 3; $i++) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/prediction-cost-worker.php'), (string) $actor->id,
                    $costRequest, (string) $snapshot, (string) $result->id], base_path(), [
                        'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test',
                        'DB_URL' => '', 'LOG_CHANNEL' => 'null', 'PREDICTION_MARKETS_PAPER_ENABLED' => '(false)',
                    ]);
                $worker->setTimeout(20);
                $worker->start();
                $costWorkers[] = $worker;
                $workers[] = $worker;
            }
            $costCalls = 0;
            foreach ($costWorkers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                $output = json_decode($worker->getOutput(), true);
                $this->assertContains($output['status'], ['completed', 'pending_or_interrupted']);
                $costCalls += $output['http_calls'];
            }
            $this->assertSame(3, $costCalls);
            $this->assertSame(2, DB::table('pm_data_requests')->where('user_id', $actor->id)->count());
            $costResult = DB::table('pm_data_results as r')->join('pm_data_requests as q', 'q.id', '=', 'r.request_id')
                ->where('q.user_id', $actor->id)->where('q.request_id', $costRequest)->value('r.payload');
            $this->assertSame('0.021900', json_decode($costResult, true)['calculation']['total_net_fee']);
            $costId = DB::table('pm_data_results as r')->join('pm_data_requests as q', 'q.id', '=', 'r.request_id')
                ->where('q.user_id', $actor->id)->where('q.request_id', $costRequest)->value('r.id');
            $feeRequest = (string) Str::uuid();
            $feeWorkers = [];
            for ($i = 0; $i < 3; $i++) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/prediction-fee-worker.php'), (string) $actor->id,
                    $feeRequest, (string) $costId], base_path(), [
                        'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test',
                        'DB_URL' => '', 'LOG_CHANNEL' => 'null',
                    ]);
                $worker->setTimeout(20);
                $worker->start();
                $feeWorkers[] = $worker;
                $workers[] = $worker;
            }
            $feeCalls = 0;
            foreach ($feeWorkers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                $output = json_decode($worker->getOutput(), true);
                $this->assertContains($output['status'], ['completed', 'pending_or_interrupted']);
                $feeCalls += $output['http_calls'];
            }
            $this->assertSame(4, $feeCalls);
            $this->assertSame(3, DB::table('pm_data_requests')->where('user_id', $actor->id)->count());
            $fee = DB::table('pm_data_results as r')->join('pm_data_requests as q', 'q.id', '=', 'r.request_id')
                ->where('q.user_id', $actor->id)->where('q.request_id', $feeRequest)->value('r.payload');
            $this->assertFalse(json_decode($fee, true)['fee_applicability_verified']);
            foreach (['pm_data_requests', 'pm_data_results'] as $table) {
                $this->assertNotNull(DB::selectOne("SELECT tablename FROM pg_tables WHERE schemaname = 'mcp_trading' AND tablename = ?", [$table]));
                foreach (['update', 'delete'] as $operation) {
                    try {
                        DB::transaction(function () use ($table, $operation) {
                            $query = DB::table($table);
                            $operation === 'update' ? $query->update(['fingerprint' => 'changed']) : $query->delete();
                        });
                        $this->fail('Immutable observation changed');
                    } catch (QueryException $e) {
                        $this->assertStringContainsString('Prediction market history is immutable', $e->getMessage());
                    }
                }
            }
            $migration = require database_path('migrations/2026_12_06_000048_create_prediction_market_observations.php');
            try {
                $migration->down();
                $this->fail('Destructive rollback accepted');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('Forward-only', $e->getMessage());
            }
            $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
        } finally {
            CarbonImmutable::setTestNow();
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            // Guarded fixture database only; include all FK dependents, never use CASCADE.
            DB::statement('TRUNCATE "mcp_trading"."kalshi_fee_contexts", "mcp_trading"."pm_data_results", "mcp_trading"."pm_data_requests", "mcp_trading"."pm_evaluations", "mcp_trading"."pm_forecasts", "mcp_trading"."pm_evidence", "mcp_trading"."pm_snapshots", "mcp_trading"."pm_runs", "mcp_trading"."pm_markets", "mcp_trading"."pm_events" RESTART IDENTITY');
            $actor->delete();
        }
    }
}
