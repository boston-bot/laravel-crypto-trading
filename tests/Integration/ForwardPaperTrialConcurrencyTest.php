<?php

namespace Tests\Integration;

use App\Models\PaperTrading\ForwardPaperState;
use App\Models\PaperTrading\ForwardPaperStep;
use App\Models\PaperTrading\ForwardPaperTrial;
use App\Services\Execution\LivePolicies;
use App\Support\Mcp\TestDatabaseGuard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\ExecutionJournalFixture;
use Tests\Support\ForwardPaperFixture;
use Tests\Support\SignalExecutionFixture;
use Tests\Support\StrategySignalFixture;
use Tests\TestCase;

class ForwardPaperTrialConcurrencyTest extends TestCase
{
    private ?int $fixture = null;

    protected function tearDown(): void
    {
        if ($this->fixture !== null) {
            TestDatabaseGuard::check(DB::connection()->getDriverName(), DB::connection()->getDatabaseName(), 'postgres');
            DB::transaction(function () {
                $ids = ForwardPaperTrial::where('mcp_connection_id', $this->fixture)->pluck('id');
                foreach (['mcp_forward_paper_reviews', 'mcp_forward_paper_steps', 'mcp_forward_paper_trials'] as $table) {
                    DB::statement('ALTER TABLE "mcp_trading"."'.$table.'" DISABLE TRIGGER USER');
                }
                DB::table('mcp_forward_paper_reviews')->whereIn('trial_id', $ids)->delete();
                DB::table('mcp_forward_paper_steps')->whereIn('trial_id', $ids)->delete();
                DB::table('mcp_forward_paper_books')->whereIn('trial_id', $ids)->delete();
                DB::table('mcp_forward_paper_trials')->whereIn('id', $ids)->delete();
                foreach (['mcp_forward_paper_reviews', 'mcp_forward_paper_steps', 'mcp_forward_paper_trials'] as $table) {
                    DB::statement('ALTER TABLE "mcp_trading"."'.$table.'" ENABLE TRIGGER USER');
                }
            });
            ExecutionJournalFixture::cleanup($this->fixture);
        }
        parent::tearDown();
    }

    public function test_parallel_starts_and_ticks_commit_one_pair_and_restart_preserves_cash(): void
    {
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-10-19T13:29:00Z'));
        [$c] = StrategySignalFixture::seed();
        $this->fixture = $c->id;
        app(LivePolicies::class)->apply($c, $c->user_id, 0, (string) Str::uuid(), array_intersect_key(ForwardPaperFixture::policy(), array_flip(LivePolicies::FIELDS)));
        $ids = $this->race('start', (string) Str::uuid());
        $this->assertCount(1, array_unique($ids));
        $this->assertSame(2, ForwardPaperState::where('trial_id', $ids[0])->count());
        $outcomes = array_map(fn ($v) => json_decode($v, true), $this->race('tick', 'unused'));
        $this->assertCount(1, array_filter($outcomes, fn ($v) => ! ($v['duplicate'] ?? false)));
        $this->assertSame(1, ForwardPaperStep::where('trial_id', $ids[0])->count());
        foreach (ForwardPaperState::where('trial_id', $ids[0])->get() as $book) {
            $this->assertSame('500', $book->state['cash']);
            $this->assertSame(2, $book->version);
        }
        $this->race('tick', 'unused');
        $this->assertSame(1, ForwardPaperStep::where('trial_id', $ids[0])->count());
        $reviews = $this->race('review', (string) Str::uuid());
        $this->assertCount(1, array_unique($reviews));
        $this->assertSame(1, DB::table('mcp_forward_paper_reviews')->where('trial_id', $ids[0])->count());
        $this->assertSame(1, ForwardPaperStep::where('trial_id', $ids[0])->count());
        config(['strategy_experiments.forward_paper_enabled' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-10-19T13:45:00Z'));
        $input = SignalExecutionFixture::quote($c, patch: ['execution_reads.tradability.fields.fractional_tradability' => 'tradable']);
        $this->assertSame(1, DB::table('jobs')->where('queue', 'forward-paper')->count());
        $this->assertStringNotContainsString('bid_size', DB::table('jobs')->where('queue', 'forward-paper')->sole()->payload);
        $job = Queue::connection('mcp_forward_paper')->pop('forward-paper');
        $this->assertNotNull($job);
        $job->fire();
        $this->assertSame(0, DB::table('jobs')->where('queue', 'forward-paper')->count());
        $this->assertSame(2, ForwardPaperStep::where('trial_id', $ids[0])->count());
        $this->assertSame('input:'.$input->id, ForwardPaperStep::where('trial_id', $ids[0])->latest('id')->first()->event_key);
        $this->assertSame('mcp_trading', DB::selectOne("SELECT schemaname FROM pg_tables WHERE tablename='mcp_forward_paper_trials'")->schemaname);
    }

    private function race(string $action, string $request): array
    {
        $workers = [];
        try {
            for ($i = 0; $i < 3; $i++) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/mcp-forward-paper-worker.php'), (string) $this->fixture, $action, $request], base_path(),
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
