<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PredictionMarketFoundationTest extends TestCase
{
    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql_test') {
            $this->markTestSkipped('Dedicated PostgreSQL fixture required.');
        }
        parent::setUp();
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
    }

    public function test_concurrent_ingestion_deduplicates_history_and_postgres_blocks_mutation(): void
    {
        $actor = User::factory()->create();
        $workers = [];
        try {
            for ($i = 0; $i < 3; $i++) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/prediction-ingestion-worker.php'), (string) $actor->id], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test',
                    'DB_URL' => '', 'LOG_CHANNEL' => 'null', 'PREDICTION_MARKETS_PAPER_ENABLED' => '(false)',
                ]);
                $worker->setTimeout(20);
                $worker->start();
                $workers[] = $worker;
            }
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                $this->assertSame('completed', json_decode($worker->getOutput(), true)['status']);
            }
            $this->assertSame(1, DB::table('pm_events')->where('user_id', $actor->id)->count());
            $market = DB::table('pm_markets')->where('user_id', $actor->id)->sole();
            $this->assertSame(1, DB::table('pm_snapshots')->where('market_id', $market->id)->count());
            $this->assertSame(3, DB::table('pm_runs')->where('user_id', $actor->id)->count());
            $this->assertSame(1, DB::table('pm_evidence')->where('user_id', $actor->id)->count());
            $this->assertSame(1, DB::table('pm_forecasts')->where('user_id', $actor->id)->count());
            $this->assertSame(2, DB::table('pm_evaluations')->count());
            foreach (['pm_events', 'pm_markets', 'pm_snapshots', 'pm_runs', 'pm_evidence', 'pm_forecasts', 'pm_evaluations'] as $table) {
                $this->assertNotNull(DB::selectOne("SELECT tablename FROM pg_tables WHERE schemaname = 'mcp_trading' AND tablename = ?", [$table]));
                foreach (['update', 'delete'] as $operation) {
                    $row = DB::table($table)->first();
                    try {
                        DB::transaction(function () use ($table, $row, $operation) {
                            $query = DB::table($table)->where('id', $row->id);
                            $operation === 'update' ? $query->update(['id' => $row->id]) : $query->delete();
                        });
                        $this->fail('Immutable history was changed');
                    } catch (QueryException $exception) {
                        $this->assertStringContainsString('Prediction market history is immutable', $exception->getMessage());
                    }
                }
            }
            $migration = require database_path('migrations/2026_12_06_000043_create_prediction_market_foundation.php');
            try {
                $migration->down();
                $this->fail('Destructive rollback accepted');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('Forward-only', $exception->getMessage());
            }
            $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            // Test database guard already ran. Only this module's synthetic fixture data is cleared.
            DB::statement('TRUNCATE "mcp_trading"."kalshi_fee_contexts", "mcp_trading"."pm_data_results", "mcp_trading"."pm_data_requests", "mcp_trading"."pm_evaluations", "mcp_trading"."pm_forecasts", "mcp_trading"."pm_evidence", "mcp_trading"."pm_snapshots", "mcp_trading"."pm_runs", "mcp_trading"."pm_markets", "mcp_trading"."pm_events" RESTART IDENTITY');
            $actor->delete();
        }
    }
}
