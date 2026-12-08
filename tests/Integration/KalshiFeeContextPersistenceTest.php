<?php

namespace Tests\Integration;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\KalshiFeeContextFixture;
use Tests\TestCase;

class KalshiFeeContextPersistenceTest extends TestCase
{
    public function test_concurrent_preparation_is_once_per_request_and_immutable(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql_test') {
            $this->markTestSkipped('Dedicated PostgreSQL fixture required.');
        }
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
        $actor = User::factory()->create();
        $workers = [];
        try {
            $ids = KalshiFeeContextFixture::seed($actor);
            $request = (string) Str::uuid();
            for ($i = 0; $i < 3; $i++) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/kalshi-fee-context-worker.php'), (string) $actor->id,
                    (string) $ids['connection'], $request, (string) $ids['decision'], (string) $ids['observation'], $ids['binding'], (string) $ids['changes']],
                    base_path(), ['APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test', 'DB_URL' => '', 'LOG_CHANNEL' => 'null']);
                $worker->setTimeout(20);
                $worker->start();
                $workers[] = $worker;
            }
            $resultIds = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                $result = json_decode($worker->getOutput(), true);
                $this->assertSame('prepared_only', $result['status']);
                $this->assertSame(1, $result['version']);
                $resultIds[] = $result['id'];
            }
            $this->assertCount(1, array_unique($resultIds));
            $this->assertSame(1, DB::table('kalshi_fee_contexts')->where('connection_id', $ids['connection'])->count());
            $this->assertNotNull(DB::selectOne("SELECT tablename FROM pg_tables WHERE schemaname = 'mcp_trading' AND tablename = 'kalshi_fee_contexts'"));
            foreach (['update', 'delete'] as $operation) {
                try {
                    DB::transaction(function () use ($operation) {
                        $query = DB::table('kalshi_fee_contexts');
                        $operation === 'update' ? $query->update(['fingerprint' => 'changed']) : $query->delete();
                    });
                    $this->fail('Fee context changed.');
                } catch (QueryException $e) {
                    $this->assertStringContainsString('Prediction market history is immutable', $e->getMessage());
                }
            }
            $migration = require database_path('migrations/2026_12_07_000051_create_kalshi_fee_contexts.php');
            try {
                $migration->down();
                $this->fail('Destructive rollback accepted.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('Forward-only', $e->getMessage());
            }
        } finally {
            CarbonImmutable::setTestNow();
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            DB::statement('TRUNCATE "mcp_trading"."kalshi_fee_contexts", "mcp_trading"."kalshi_stream_results", "mcp_trading"."kalshi_stream_requests", "mcp_trading"."kalshi_policy_versions", "mcp_trading"."kalshi_decision_records", "mcp_trading"."kalshi_fill_evidence", "mcp_trading"."kalshi_sync_results", "mcp_trading"."kalshi_sync_runs", "mcp_trading"."kalshi_connections", "mcp_trading"."pm_documents", "mcp_trading"."pm_data_results", "mcp_trading"."pm_data_requests", "mcp_trading"."pm_evaluations", "mcp_trading"."pm_forecasts", "mcp_trading"."pm_evidence", "mcp_trading"."pm_snapshots", "mcp_trading"."pm_runs", "mcp_trading"."pm_markets", "mcp_trading"."pm_events" RESTART IDENTITY');
            $actor->delete();
        }
    }
}
