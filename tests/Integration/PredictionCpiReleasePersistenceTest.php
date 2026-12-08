<?php

namespace Tests\Integration;

use App\Models\User;
use App\Services\PredictionMarkets\CpiReleaseArchive;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PredictionCpiReleasePersistenceTest extends TestCase
{
    public function test_concurrent_requests_share_exact_source_bytes_keep_receipts_and_never_qualify_history(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql_test') {
            $this->markTestSkipped('Dedicated PostgreSQL fixture required.');
        }
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
        $actor = User::factory()->create();
        $workers = [];
        $id = (string) Str::uuid();
        $second = (string) Str::uuid();
        try {
            foreach ([$id, $id, $second] as $request) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/prediction-cpi-release-worker.php'), (string) $actor->id, $request], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test',
                    'DB_URL' => '', 'LOG_CHANNEL' => 'null', 'PREDICTION_MARKETS_PAPER_ENABLED' => '(false)',
                ]);
                $worker->setTimeout(25);
                $worker->start();
                $workers[] = $worker;
            }
            $calls = 0;
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                $output = json_decode($worker->getOutput(), true, 32, JSON_THROW_ON_ERROR);
                $this->assertContains($output['status'], ['completed', 'pending_or_interrupted']);
                $calls += $output['http_calls'];
            }
            $this->assertSame(2, $calls);
            $this->assertSame(1, DB::table('pm_documents')->where('user_id', $actor->id)->count());
            $this->assertSame(2, DB::table('pm_data_requests')->where('user_id', $actor->id)->count());
            $this->assertSame(2, DB::table('pm_data_results as r')->join('pm_data_requests as q', 'q.id', '=', 'r.request_id')->where('q.user_id', $actor->id)->count());
            config(['mcp.operator_emails' => [$actor->email], 'prediction_markets.enabled' => false]);
            foreach ([$id, $second] as $request) {
                $review = app(CpiReleaseArchive::class)->show($actor, $request);
                $this->assertFalse($review['historical_replay_qualified']);
                $this->assertFalse($review['eligible_for_paper']);
                $this->assertNull($review['documents'][0]['candidate']['historical_available_at']);
            }
            foreach (['pm_documents', 'pm_data_requests', 'pm_data_results'] as $table) {
                $this->assertNotNull(DB::selectOne("SELECT tablename FROM pg_tables WHERE schemaname = 'mcp_trading' AND tablename = ?", [$table]));
                foreach (['update', 'delete'] as $operation) {
                    try {
                        DB::transaction(function () use ($table, $operation) {
                            $operation === 'update' ? DB::table($table)->update([$table === 'pm_documents' ? 'sha256' : 'fingerprint' => str_repeat('0', 64)]) : DB::table($table)->delete();
                        });
                        $this->fail('Immutable archive history changed');
                    } catch (QueryException $error) {
                        $this->assertStringContainsString('Prediction market history is immutable', $error->getMessage());
                    }
                }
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
