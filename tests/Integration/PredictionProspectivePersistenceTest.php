<?php

namespace Tests\Integration;

use App\Models\Kalshi\KalshiConnection;
use App\Models\User;
use App\Services\Kalshi\KalshiDecisionHistory;
use App\Services\PredictionMarkets\KalshiCpiMarketDataProvider;
use App\Services\PredictionMarkets\MarketIngestion;
use App\Services\PredictionMarkets\ProspectiveResearch;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\KalshiMarketDataFixture;
use Tests\TestCase;

class PredictionProspectivePersistenceTest extends TestCase
{
    public function test_concurrent_forward_records_and_reviews_are_unique_and_immutable(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql_test') {
            $this->markTestSkipped('Dedicated PostgreSQL fixture required.');
        }
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
        $actor = User::factory()->create();
        $workers = [];
        try {
            config(['mcp.operator_emails' => [$actor->email], 'prediction_markets.enabled' => true,
                'prediction_markets.market_observations_enabled' => true, 'prediction_markets.prospective_research_enabled' => true]);
            Http::preventStrayRequests();
            Http::fake(['external-api.kalshi.com/*' => Http::response(['markets' => [KalshiMarketDataFixture::market()], 'cursor' => ''])]);
            app(MarketIngestion::class)->ingest($actor, app(KalshiCpiMarketDataProvider::class));
            $snapshot = DB::table('pm_snapshots as s')->join('pm_markets as m', 'm.id', '=', 's.market_id')->where('m.user_id', $actor->id)->value('s.id');
            $connection = KalshiConnection::create(['user_id' => $actor->id, 'environment' => 'production', 'state' => 'bound',
                'scope' => hash('sha256', 'SYNTHETIC'.Str::uuid()), 'credentials' => ['key_id' => 'SYNTHETIC', 'pem' => 'SYNTHETIC'], 'created_at' => now()]);
            $decision = app(KalshiDecisionHistory::class)->record($actor, $connection->id, (string) Str::uuid(), [
                'kind' => 'owner_note', 'recommendation' => 'SYNTHETIC research', 'owner_choice' => 'Continue provisionally', 'reason' => 'SYNTHETIC test',
                'source_at' => null, 'occurred_at' => null, 'provenance' => 'SYNTHETIC test', 'original_signal_ids' => [], 'execution_outcome' => 'no_order_submitted']);
            $study = (string) Str::uuid();
            $capture = (string) Str::uuid();
            $review = (string) Str::uuid();
            foreach ([['register', $study, (string) $connection->id, (string) $decision], ['capture', $capture, $study, (string) $snapshot], ['retrospective', $review, $capture, '']] as $args) {
                $workers = [];
                for ($i = 0; $i < 3; $i++) {
                    $worker = new Process([PHP_BINARY, base_path('tests/Support/prediction-prospective-worker.php'), (string) $actor->id, ...$args], base_path(), [
                        'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test', 'DB_URL' => '', 'LOG_CHANNEL' => 'null',
                    ]);
                    $worker->setTimeout(25);
                    $worker->start();
                    $workers[] = $worker;
                }
                foreach ($workers as $worker) {
                    $worker->wait();
                    $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                    $output = json_decode($worker->getOutput(), true, 32, JSON_THROW_ON_ERROR);
                    $this->assertContains($output['status'], ['completed', 'pending_or_interrupted']);
                }
                $completed = app(ProspectiveResearch::class)->show($actor, $args[1]);
                $this->assertSame('completed', $completed['status']);
                $this->assertFalse($completed['execution_authorized']);
            }
            $this->assertSame(3, DB::table('pm_data_requests')->where('user_id', $actor->id)->count());
            $this->assertSame(3, DB::table('pm_data_results as r')->join('pm_data_requests as q', 'q.id', '=', 'r.request_id')->where('q.user_id', $actor->id)->count());
            foreach (['pm_data_requests', 'pm_data_results'] as $table) {
                foreach (['update', 'delete'] as $operation) {
                    try {
                        DB::transaction(function () use ($table, $operation) {
                            $query = DB::table($table);
                            $operation === 'update' ? $query->update(['fingerprint' => str_repeat('0', 64)]) : $query->delete();
                        });
                        $this->fail('Immutable prospective record changed');
                    } catch (QueryException $e) {
                        $this->assertStringContainsString('Prediction market history is immutable', $e->getMessage());
                    }
                }
            }
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            // Dedicated test database only; mirrors the existing immutable journal integration fixtures.
            DB::statement('TRUNCATE "mcp_trading"."kalshi_fee_contexts", "mcp_trading"."kalshi_stream_results", "mcp_trading"."kalshi_stream_requests", "mcp_trading"."kalshi_policy_versions", "mcp_trading"."kalshi_decision_records", "mcp_trading"."kalshi_fill_evidence", "mcp_trading"."kalshi_sync_results", "mcp_trading"."kalshi_sync_runs", "mcp_trading"."kalshi_connections", "mcp_trading"."pm_documents", "mcp_trading"."pm_data_results", "mcp_trading"."pm_data_requests", "mcp_trading"."pm_evaluations", "mcp_trading"."pm_forecasts", "mcp_trading"."pm_evidence", "mcp_trading"."pm_snapshots", "mcp_trading"."pm_runs", "mcp_trading"."pm_markets", "mcp_trading"."pm_events" RESTART IDENTITY');
            $actor->delete();
        }
    }
}
