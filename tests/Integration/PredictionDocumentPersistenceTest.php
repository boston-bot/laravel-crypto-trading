<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PredictionDocumentPersistenceTest extends TestCase
{
    public function test_concurrent_local_imports_share_bytes_and_keep_separate_receipts_without_http(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql_test') {
            $this->markTestSkipped('Dedicated PostgreSQL fixture required.');
        }
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
        $actor = User::factory()->create();
        $file = tempnam(sys_get_temp_dir(), 'pm-local-concurrency-');
        file_put_contents($file, "%PDF-1.7\nSYNTHETIC concurrency\n%%EOF\n");
        $workers = [];
        try {
            $request = (string) Str::uuid();
            foreach ([$request, $request, (string) Str::uuid()] as $uuid) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/prediction-document-worker.php'), (string) $actor->id, $uuid, $file], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test', 'DB_URL' => '', 'LOG_CHANNEL' => 'null',
                ]);
                $worker->setTimeout(20);
                $worker->start();
                $workers[] = $worker;
            }
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                $result = json_decode($worker->getOutput(), true);
                $this->assertContains($result['status'], ['completed', 'pending_or_interrupted']);
                $this->assertSame(0, $result['http_calls']);
            }
            $this->assertSame(1, DB::table('pm_documents')->where('user_id', $actor->id)->count());
            $this->assertSame(2, DB::table('pm_data_requests')->where('user_id', $actor->id)->count());
            $this->assertSame(2, DB::table('pm_data_results as r')->join('pm_data_requests as q', 'q.id', '=', 'r.request_id')->where('q.user_id', $actor->id)->count());
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            unlink($file);
            DB::statement('TRUNCATE "mcp_trading"."kalshi_fee_contexts", "mcp_trading"."pm_documents", "mcp_trading"."pm_data_results", "mcp_trading"."pm_data_requests" RESTART IDENTITY');
            $actor->delete();
        }
    }

    public function test_concurrent_collection_and_content_deduplication_preserve_immutable_bytes(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql_test') {
            $this->markTestSkipped('Dedicated PostgreSQL fixture required.');
        }
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
        $actor = User::factory()->create();
        $workers = [];
        try {
            $request = (string) Str::uuid();
            foreach ([$request, $request, (string) Str::uuid()] as $uuid) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/prediction-document-worker.php'), (string) $actor->id, $uuid], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test',
                    'DB_URL' => '', 'LOG_CHANNEL' => 'null',
                ]);
                $worker->setTimeout(20);
                $worker->start();
                $workers[] = $worker;
            }
            $calls = 0;
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                $output = json_decode($worker->getOutput(), true);
                $this->assertContains($output['status'], ['completed', 'pending_or_interrupted']);
                $calls += $output['http_calls'];
            }
            $this->assertSame(2, $calls);
            $this->assertSame(1, DB::table('pm_documents')->where('user_id', $actor->id)->count());
            $this->assertSame(2, DB::table('pm_data_requests')->where('user_id', $actor->id)->count());
            $this->assertNotNull(DB::selectOne("SELECT tablename FROM pg_tables WHERE schemaname = 'mcp_trading' AND tablename = 'pm_documents'"));
            foreach (['update', 'delete'] as $operation) {
                try {
                    DB::transaction(function () use ($operation, $actor) {
                        $query = DB::table('pm_documents')->where('user_id', $actor->id);
                        $operation === 'update' ? $query->update(['body_base64' => 'corrupt']) : $query->delete();
                    });
                    $this->fail('Document history changed.');
                } catch (QueryException $e) {
                    $this->assertStringContainsString('Prediction market history is immutable', $e->getMessage());
                }
            }
            $migration = require database_path('migrations/2026_12_07_000050_create_prediction_market_documents.php');
            try {
                $migration->down();
                $this->fail('Destructive rollback accepted.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('Forward-only', $e->getMessage());
            }
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            DB::statement('TRUNCATE "mcp_trading"."kalshi_fee_contexts", "mcp_trading"."pm_documents", "mcp_trading"."pm_data_results", "mcp_trading"."pm_data_requests" RESTART IDENTITY');
            $actor->delete();
        }
    }
}
