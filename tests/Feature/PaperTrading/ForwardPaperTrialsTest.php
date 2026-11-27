<?php

namespace Tests\Feature\PaperTrading;

use App\Jobs\ProcessForwardPaperInput;
use App\Models\PaperTrading\ForwardPaperState as Book;
use App\Models\PaperTrading\ForwardPaperStep as Step;
use App\Models\PaperTrading\MarketInput;
use App\Services\Broker\Agentic\BrokerGateway;
use App\Services\Execution\LivePolicies;
use App\Services\Monitoring\Monitor;
use App\Services\PaperTrading\Experiments\ExperimentDefinition;
use App\Services\PaperTrading\Experiments\ForwardPaperBook;
use App\Services\PaperTrading\Experiments\ForwardPaperTrials;
use App\Services\PaperTrading\SymbolUniverse;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ExternalOrderGateway;
use Tests\Support\ForwardPaperFixture;
use Tests\Support\SignalExecutionFixture;
use Tests\Support\StrategySignalFixture;
use Tests\TestCase;

class ForwardPaperTrialsTest extends TestCase
{
    use RefreshDatabase;

    private function registered(): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-19T13:29:00Z'));
        [$c] = StrategySignalFixture::seed();
        $policy = array_intersect_key(ForwardPaperFixture::policy(), array_flip(LivePolicies::FIELDS));
        app(LivePolicies::class)->apply($c, $c->user_id, 0, (string) Str::uuid(), $policy);
        config(['strategy_experiments.forward_paper_enabled' => true]);
        Queue::fake();
        $service = app(ForwardPaperTrials::class);
        $trial = $service->start($c, $c->user_id, (string) Str::uuid());
        $this->travelTo(CarbonImmutable::parse('2026-10-19T13:30:05Z'));
        $service->tick($c, $c->user_id);

        return [$c, $trial];
    }

    private function quote($c, string $bid = '101.50', string $ask = '101.60')
    {
        app()->instance(BrokerGateway::class, new ExternalOrderGateway);
        app(Monitor::class)->sync($c->id, 'forward-paper-fixture:'.Str::uuid());

        return SignalExecutionFixture::quote($c, $bid, $ask, patch: ['execution_reads.tradability.fields.fractional_tradability' => 'tradable']);
    }

    public function test_two_books_use_fresh_inputs_without_live_positions_orders_or_existing_paper_ledger(): void
    {
        [$c, $trial] = $this->registered();
        $before = $this->protectedState();
        $this->travelTo(CarbonImmutable::parse('2026-10-19T13:45:00Z'));
        $input = $this->quote($c);
        Http::fake(fn () => throw new \RuntimeException('Paper processing must read stored evidence only.'));
        (new ProcessForwardPaperInput($input->id))->handle(app(ForwardPaperTrials::class));
        $rows = Book::where('trial_id', $trial->id)->get()->keyBy('variant');
        $this->assertNotEmpty($rows['baseline']->state['positions'], json_encode(Step::latest('id')->first()->payload));
        $this->assertSame($rows['baseline']->state, $rows['candidate']->state);
        $this->assertSame($before, $this->protectedState());
        $this->assertStringNotContainsString('positions', DB::table('mcp_forward_paper_books')->value('state'));
        $this->assertStringNotContainsString('policy', DB::table('mcp_forward_paper_trials')->value('definition'));
        $count = Step::count();
        (new ProcessForwardPaperInput($input->id))->handle(app(ForwardPaperTrials::class));
        $this->assertSame($count, Step::count());
        $this->assertSame(3, $rows['baseline']->version);
        Http::assertNothingSent();
        $this->assertContains('DEMO', ForwardPaperTrials::holdings($c));
        $this->assertContains('DEMO', app(SymbolUniverse::class)->holdings($c, now()->toImmutable()));
    }

    public function test_late_queue_job_cannot_rewind_clock_to_fill_from_a_stale_quote(): void
    {
        [$c] = $this->registered();
        $this->travelTo(CarbonImmutable::parse('2026-10-19T13:45:00Z'));
        $input = $this->quote($c);
        $this->travel(30)->seconds();
        (new ProcessForwardPaperInput($input->id))->handle(app(ForwardPaperTrials::class));
        foreach (Book::all() as $row) {
            $this->assertSame([], $row->state['positions']);
            $this->assertSame('500', $row->state['cash']);
        }
        $this->assertSame('2026-10-19T13:45:30.000000Z', Step::latest('id')->first()->payload['frame']['at']);
    }

    public function test_input_before_registration_or_other_account_never_advances_the_books(): void
    {
        [$c] = $this->registered();
        $input = MarketInput::where('mcp_connection_id', $c->id)->oldest('id')->first();
        // Registration is at 13:29; explicitly insert a synthetic earlier input without changing original evidence.
        $copy = $input->replicate()->fill(['request_id' => (string) Str::uuid(), 'recorded_at' => now()->subHour()]);
        $copy->save();
        $before = Book::pluck('version')->all();
        $this->assertSame('input_outside_trial', app(ForwardPaperTrials::class)->tick($c, $c->user_id, $copy->id)['ignored']);
        $this->assertSame($before, Book::pluck('version')->all());
    }

    public function test_checkpoint_corruption_and_policy_change_stop_both_books_atomically(): void
    {
        [$c] = $this->registered();
        $candidate = Book::where('variant', 'candidate')->sole();
        $candidate->fill(['state' => array_replace($candidate->state, ['cash' => '999'])])->save();
        $this->travelTo(CarbonImmutable::parse('2026-10-19T13:45:00Z'));
        $input = $this->quote($c);
        try {
            app(ForwardPaperTrials::class)->tick($c, $c->user_id, $input->id);
            $this->fail('Corrupt checkpoint accepted.');
        } catch (HttpException $e) {
            $this->assertStringContainsString('checkpoint fingerprint', $e->getMessage());
        }
        $this->assertSame(2, Book::where('variant', 'baseline')->sole()->version);
        $this->assertSame(1, Step::count());
    }

    public function test_no_reset_registration_policy_changes_and_disabled_gate_are_enforced(): void
    {
        [$c, $trial] = $this->registered();
        $service = app(ForwardPaperTrials::class);
        $this->assertSame($trial->id, $service->start($c, $c->user_id, $trial->request_id)->id);
        $policy = array_intersect_key(ForwardPaperFixture::policy(), array_flip(LivePolicies::FIELDS));
        app(LivePolicies::class)->apply($c, $c->user_id, 1, (string) Str::uuid(), array_replace($policy, ['max_open_positions' => 10]));
        $this->assertSame('live_policy_changed', $service->report($c, $c->user_id)['blocked_reason']);
        $this->artisan('mcp:forward-paper', ['action' => 'tick', '--account' => (string) $c->id])->assertFailed();
        config(['strategy_experiments.forward_paper_enabled' => false]);
        $this->assertTrue($service->tick($c, $c->user_id)['disabled']);
        $this->artisan('mcp:forward-paper', ['action' => 'report', '--account' => (string) $c->id])->assertSuccessful();
        config(['mcp.operator_emails' => []]);
        $this->artisan('mcp:forward-paper', ['--account' => (string) $c->id])->assertFailed();
    }

    public function test_journal_deltas_reconstruct_current_state_from_opening_cash(): void
    {
        [$c, $trial] = $this->registered();
        $this->travelTo(CarbonImmutable::parse('2026-10-19T13:45:00Z'));
        $input = $this->quote($c);
        app(ForwardPaperTrials::class)->tick($c, $c->user_id, $input->id);
        foreach (Book::all() as $book) {
            $state = ForwardPaperBook::initial('500');
            foreach (Step::where('trial_id', $trial->id)->orderBy('id')->get() as $step) {
                $event = $step->payload['books'][$book->variant];
                $this->assertSame(ExperimentDefinition::hash($state), $event['before_hash']);
                $state = array_replace($state, $event['delta']);
                $this->assertSame(ExperimentDefinition::hash($state), $event['after_hash']);
            }
            $this->assertSame($book->state, $state);
        }
        $this->assertSame('passed', app(ForwardPaperTrials::class)->verify($c, $c->user_id)['status']);
        $this->expectException(QueryException::class);
        DB::table('mcp_forward_paper_steps')->update(['event_key' => 'changed']);
    }

    private function protectedState(): array
    {
        return array_map(fn ($table) => DB::table($table)->count(), ['mcp_execution_intents', 'mcp_execution_fills', 'mcp_paper_sim_orders',
            'mcp_execution_policies', 'mcp_strategy_watchlist_reads']);
    }
}
