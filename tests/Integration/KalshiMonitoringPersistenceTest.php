<?php

namespace Tests\Integration;

use App\Models\User;
use App\Services\Kalshi\KalshiDecisionHistory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class KalshiMonitoringPersistenceTest extends TestCase
{
    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql_test') {
            $this->markTestSkipped('Dedicated PostgreSQL required.');
        }
        parent::setUp();
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
    }

    public function test_concurrent_binding_and_request_publication_deduplicate_and_preserve_immutable_history(): void
    {
        $actor = User::factory()->create();
        config(['mcp.operator_emails' => [$actor->email]]);
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_ED25519]);
        $pem = '';
        openssl_pkey_export($key, $pem);
        $input = tempnam(sys_get_temp_dir(), 'kalshi-synthetic-');
        chmod($input, 0600);
        file_put_contents($input, json_encode(['actor' => $actor->id, 'key_id' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', 'pem' => $pem, 'request' => (string) Str::uuid()]));
        $workers = [];
        try {
            for ($i = 0; $i < 3; $i++) {
                $p = new Process([PHP_BINARY, base_path('tests/Support/kalshi-monitor-worker.php'), $input], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test', 'DB_URL' => '', 'LOG_CHANNEL' => 'null']);
                $p->setTimeout(30);
                $p->start();
                $workers[] = $p;
            }
            $reports = [];
            foreach ($workers as $p) {
                $p->wait();
                $this->assertTrue($p->isSuccessful(), $p->getOutput().$p->getErrorOutput());
                $reports[] = json_decode($p->getOutput(), true, 32, JSON_THROW_ON_ERROR);
            }
            $this->assertCount(1, array_unique(array_column($reports, 'connection_id')));
            $this->assertCount(1, array_unique(array_column($reports, 'run_id')));
            foreach (['connections', 'sync_runs', 'sync_results', 'fill_evidence'] as $suffix) {
                $this->assertDatabaseCount('kalshi_'.$suffix, 1);
            }
            $id = $reports[0]['connection_id'];
            $decisionId = app(KalshiDecisionHistory::class)->record($actor, $id, (string) Str::uuid(), ['kind' => 'owner_note', 'recommendation' => null,
                'owner_choice' => 'Synthetic choice', 'reason' => 'Fixture only', 'source_at' => null, 'occurred_at' => null,
                'provenance' => 'Test fixture', 'original_signal_ids' => [], 'execution_outcome' => 'no_order_submitted']);
            $policyInput = json_decode(file_get_contents($input), true);
            $policyInput['policy_request'] = (string) Str::uuid();
            $policyInput['decision'] = $decisionId;
            file_put_contents($input, json_encode($policyInput));
            $policyWorkers = [];
            for ($i = 0; $i < 3; $i++) {
                $p = new Process([PHP_BINARY, base_path('tests/Support/kalshi-monitor-worker.php'), $input], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test', 'DB_URL' => '', 'LOG_CHANNEL' => 'null']);
                $p->setTimeout(30);
                $p->start();
                $workers[] = $p;
                $policyWorkers[] = $p;
            }
            $policyIds = [];
            foreach ($policyWorkers as $p) {
                $p->wait();
                $this->assertTrue($p->isSuccessful(), $p->getOutput().$p->getErrorOutput());
                $policyIds[] = json_decode($p->getOutput(), true)['policy_id'];
            }
            $this->assertCount(1, array_unique($policyIds));
            $this->assertDatabaseCount('kalshi_policy_versions', 1);
            foreach (['sync_runs', 'sync_results', 'fill_evidence', 'decision_records', 'policy_versions'] as $suffix) {
                $table = 'kalshi_'.$suffix;
                $this->assertNotNull(DB::selectOne("SELECT tablename FROM pg_tables WHERE schemaname = 'mcp_trading' AND tablename = ?", [$table]));
                foreach (['update', 'delete'] as $operation) {
                    try {
                        DB::transaction(fn () => $operation === 'update' ? DB::table($table)->update(['id' => DB::table($table)->value('id')]) : DB::table($table)->delete());
                        $this->fail('History was mutated');
                    } catch (QueryException $e) {
                        $this->assertStringContainsString('immutable', $e->getMessage());
                    }
                }
            }
            try {
                DB::transaction(fn () => DB::table('kalshi_connections')->where('id', $id)->update(['environment' => 'production']));
                $this->fail('Binding changed');
            } catch (QueryException $e) {
                $this->assertStringContainsString('immutable', $e->getMessage());
            }
            $migration = require database_path('migrations/2026_12_06_000046_create_kalshi_monitoring.php');
            try {
                $migration->down();
                $this->fail('Destructive rollback');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('Forward-only', $e->getMessage());
            }
        } finally {
            foreach ($workers as $p) {
                if ($p->isRunning()) {
                    $p->stop();
                }
            }
            unlink($input);
            DB::statement('TRUNCATE "mcp_trading"."kalshi_fee_contexts", "mcp_trading"."kalshi_stream_results", "mcp_trading"."kalshi_stream_requests", "mcp_trading"."kalshi_policy_versions", "mcp_trading"."kalshi_decision_records", "mcp_trading"."kalshi_fill_evidence", "mcp_trading"."kalshi_sync_results", "mcp_trading"."kalshi_sync_runs", "mcp_trading"."kalshi_connections" RESTART IDENTITY');
            $actor->delete();
        }
    }
}
