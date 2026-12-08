<?php

namespace Tests\Integration;

use App\Models\User;
use App\Services\PredictionMarkets\PredictionReplay;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PredictionReplayPersistenceTest extends TestCase
{
    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql_test') {
            $this->markTestSkipped('Dedicated PostgreSQL fixture required.');
        }
        parent::setUp();
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
    }

    public function test_concurrent_registration_replay_and_holdout_converge_with_immutable_schema_history(): void
    {
        $actor = User::factory()->create();
        $id = (string) Str::uuid();
        $workers = [];
        try {
            for ($i = 0; $i < 3; $i++) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/prediction-replay-worker.php'), (string) $actor->id, $id], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test',
                    'DB_URL' => '', 'LOG_CHANNEL' => 'null', 'PREDICTION_MARKETS_PAPER_ENABLED' => '(false)',
                ]);
                $worker->setTimeout(25);
                $worker->start();
                $workers[] = $worker;
            }
            $outputs = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                $outputs[] = json_decode($worker->getOutput(), true, 32, JSON_THROW_ON_ERROR);
            }
            $this->assertSame($outputs[0], $outputs[1]);
            $this->assertSame($outputs[1], $outputs[2]);
            $this->assertSame('fitted', $outputs[0]['calibration_status']);
            $record = DB::table('pm_replay_experiments')->where('user_id', $actor->id)->sole();
            $this->assertSame(3, DB::table('pm_replay_results')->where('experiment_id', $record->id)->count());
            $this->assertSame(hash('sha256', $record->manifest), $record->fingerprint);
            config(['mcp.operator_emails' => [$actor->email], 'prediction_markets.enabled' => false]);
            $review = app(PredictionReplay::class)->review($actor, $id);
            $this->assertSame($review['results']['development']['calibration'], $review['results']['holdout']['calibration']);
            $this->assertSame($outputs[0]['artifact_hash'], $review['results']['development']['calibration']['fingerprint']);
            $this->assertFalse($review['results']['holdout']['execution_authorized']);
            $this->assertSame($outputs[0]['robustness'], hash('sha256', json_encode($review['results']['robustness'], JSON_THROW_ON_ERROR)));
            $this->assertFalse($review['results']['robustness']['eligible_for_paper']);
            foreach (['pm_replay_experiments', 'pm_replay_results'] as $table) {
                $this->assertNotNull(DB::selectOne("SELECT tablename FROM pg_tables WHERE schemaname = 'mcp_trading' AND tablename = ?", [$table]));
                foreach (['update', 'delete'] as $operation) {
                    try {
                        DB::transaction(function () use ($table, $operation, $record) {
                            $query = DB::table($table)->where($table === 'pm_replay_experiments' ? 'id' : 'experiment_id', $record->id);
                            $operation === 'update' ? $query->update(['fingerprint' => str_repeat('0', 64)]) : $query->delete();
                        });
                        $this->fail('Immutable replay changed');
                    } catch (QueryException $e) {
                        $this->assertStringContainsString('Prediction market history is immutable', $e->getMessage());
                    }
                }
            }
            $migration = require database_path('migrations/2026_12_07_000052_create_prediction_replays.php');
            try {
                $migration->down();
                $this->fail('Destructive rollback accepted');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Forward-only', $e->getMessage());
            }
            $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            DB::statement('TRUNCATE "mcp_trading"."pm_replay_results", "mcp_trading"."pm_replay_experiments" RESTART IDENTITY');
            $actor->delete();
        }
    }
}
