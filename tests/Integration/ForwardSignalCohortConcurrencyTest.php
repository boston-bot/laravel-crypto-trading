<?php

namespace Tests\Integration;

use App\Models\PaperTrading\ForwardSignalCohort;
use App\Models\PaperTrading\ForwardSignalObservation;
use App\Models\PaperTrading\StrategyCycle;
use App\Support\Mcp\TestDatabaseGuard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\ExecutionJournalFixture;
use Tests\Support\LiveBrokerGateway;
use Tests\Support\LiveExecutionFixture as F;
use Tests\TestCase;

class ForwardSignalCohortConcurrencyTest extends TestCase
{
    private ?int $fixture = null;

    protected function tearDown(): void
    {
        if ($this->fixture !== null) {
            TestDatabaseGuard::check(DB::connection()->getDriverName(), DB::connection()->getDatabaseName(), 'postgres');
            DB::transaction(function () {
                foreach (['mcp_forward_signal_observations', 'mcp_forward_signal_cohorts'] as $table) {
                    DB::statement('ALTER TABLE "mcp_trading"."'.$table.'" DISABLE TRIGGER USER');
                }
                DB::table('mcp_forward_signal_observations')->whereIn('cohort_id', ForwardSignalCohort::where('mcp_connection_id', $this->fixture)->select('id'))->delete();
                DB::table('mcp_forward_signal_cohorts')->where('mcp_connection_id', $this->fixture)->delete();
                foreach (['mcp_forward_signal_observations', 'mcp_forward_signal_cohorts'] as $table) {
                    DB::statement('ALTER TABLE "mcp_trading"."'.$table.'" ENABLE TRIGGER USER');
                }
            });
            ExecutionJournalFixture::cleanup($this->fixture);
        }
        parent::tearDown();
    }

    public function test_parallel_registration_and_capture_create_one_cohort_and_one_pair(): void
    {
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-10-19T14:00:00Z'));
        [$c, $base] = F::seed(new LiveBrokerGateway);
        $this->fixture = $c->id;
        $registered = $this->race('start', (string) Str::uuid());
        $this->assertCount(1, array_unique($registered));
        $cycle = StrategyCycle::findOrFail($base->cycle_id)->replicate();
        $cycle->fill(['position_source' => 'live', 'cycle_at' => now()->addMicrosecond()])->save();
        $payload = $base->payload;
        $payload['mode'] = 'live_strategy_signal_evidence';
        $payload['evidence']['cycle_id'] = $cycle->id;
        $base->replicate()->fill(['cycle_id' => $cycle->id, 'position_source' => 'live', 'payload' => $payload,
            'input_fingerprint' => hash('sha256', json_encode($payload['evidence'], JSON_THROW_ON_ERROR))])->save();
        $counts = $this->race('record', 'unused');
        $this->assertSame(1, array_sum(array_map('intval', $counts)));
        $this->assertSame(1, ForwardSignalObservation::where('cohort_id', $registered[0])->count());
        $this->assertSame('mcp_trading', DB::selectOne("SELECT schemaname FROM pg_tables WHERE tablename = 'mcp_forward_signal_cohorts'")->schemaname);
    }

    private function race(string $mode, string $request): array
    {
        $workers = [];
        try {
            for ($i = 0; $i < 3; $i++) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/mcp-forward-signals-worker.php'), (string) $this->fixture, $mode, $request], base_path(),
                    ['APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql_test', 'DB_URL' => '', 'LOG_CHANNEL' => 'null']);
                $worker->setTimeout(30);
                $worker->start();
                $workers[] = $worker;
            }

            return array_map(function ($worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());

                return trim($worker->getOutput());
            }, $workers);
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
        }
    }
}
