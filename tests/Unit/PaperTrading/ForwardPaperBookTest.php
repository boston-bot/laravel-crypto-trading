<?php

namespace Tests\Unit\PaperTrading;

use App\Services\PaperTrading\Experiments\ForwardPaperAccounting;
use App\Services\PaperTrading\Experiments\ForwardPaperBook;
use App\Services\PaperTrading\SignalParameters;
use App\Support\Mcp\Decimal;
use Tests\Support\ForwardPaperFixture as F;
use Tests\Support\PaperActionFixture as Actions;
use Tests\TestCase;

class ForwardPaperBookTest extends TestCase
{
    private function opening(): array
    {
        return $this->advance(ForwardPaperBook::initial('500'), F::frame('2026-10-19T13:30:05Z'))['state'];
    }

    private function advance(array $book, array $frame, bool $candidate = false, array $policy = []): array
    {
        return app(ForwardPaperBook::class)->advance($book, $frame, SignalParameters::current()['values'], F::policy($policy), $candidate);
    }

    public function test_normal_market_books_have_identical_fills_and_independent_exact_cash_and_gap_exit(): void
    {
        $start = $this->opening();
        $a = $this->advance($start, F::frame());
        $b = $this->advance($start, F::frame(), true);
        $this->assertSame($a, $b);
        $this->assertNotEmpty($a['state']['positions']);
        $fill = collect($a['events'])->firstWhere('kind', 'fill');
        $expected = Decimal::from('500')->minus(Decimal::from($fill['quantity'])->multipliedBy(Decimal::from($fill['price'])))->minus(Decimal::from($fill['fee']));
        $this->assertSame(0, $expected->compareTo(Decimal::from($a['state']['cash'])));
        $frame = F::frame('2026-10-19T14:00:00Z', ['bid' => '85', 'ask' => '85.10']);
        $frame['gap'] = true;
        $exit = $this->advance($a['state'], $frame);
        $this->assertSame([], $exit['state']['positions']);
        $this->assertSame(1, $exit['state']['closed_trades']);
        $this->assertSame('84.91500000', collect($exit['events'])->firstWhere('kind', 'fill')['price']);
        $this->assertSame(1, $exit['state']['gaps']);
        $this->assertSame('500', $start['cash']);
        $this->assertSame([], $start['positions']);
    }

    public function test_weak_market_candidate_uses_half_risk_and_baseline_and_breakouts_stay_blocked(): void
    {
        $start = $this->opening();
        $frame = F::frame(profile: ['market' => ['filter' => 'off'], 'entry_blockers' => ['market_filter_off']]);
        $baseline = $this->advance($start, $frame);
        $candidate = $this->advance($start, $frame, true);
        $this->assertSame([], $baseline['state']['positions']);
        $this->assertNotEmpty($candidate['state']['positions']);
        $half = $this->advance($start, F::frame(), false, ['risk_per_trade_pct' => '0.125']);
        $this->assertSame($half['state']['cash'], $candidate['state']['cash']);
        $this->assertSame($half['state']['positions']['DEMO']['quantity'], $candidate['state']['positions']['DEMO']['quantity']);
        $this->assertSame('off', $candidate['state']['positions']['DEMO']['entry_regime']);
        $frame['symbols']['DEMO']['profile']['setup'] = 'breakout';
        $this->assertSame([], $this->advance($start, $frame, true)['state']['positions']);
    }

    public function test_partial_fills_survive_restart_and_repolling_never_replenishes_liquidity(): void
    {
        $frame = F::frame(quote: ['ask_size' => '0.01', 'liquidity_key' => 'same-book']);
        $first = $this->advance($this->opening(), $frame);
        $this->assertSame('0.010000', $first['state']['positions']['DEMO']['quantity']);
        $this->assertArrayHasKey('DEMO', $first['state']['pending']);
        $again = F::frame('2026-10-19T13:45:05Z', ['ask_size' => '0.01', 'liquidity_key' => 'same-book']);
        $repeat = $this->advance(json_decode(json_encode($first['state']), true), $again);
        $this->assertSame('0.010000', $repeat['state']['positions']['DEMO']['quantity']);
        $later = $this->advance($repeat['state'], F::frame('2026-10-19T13:45:10Z'));
        $this->assertSame([], $later['state']['pending']);
        $this->assertGreaterThan(0, Decimal::from($later['state']['positions']['DEMO']['quantity'])->compareTo(Decimal::from('0.01')));
    }

    public function test_missing_marks_and_opening_baseline_block_buys_but_do_not_hide_held_stop_exits(): void
    {
        $late = $this->advance(ForwardPaperBook::initial('500'), F::frame());
        $this->assertSame([], $late['state']['positions']);
        $held = $this->advance($this->opening(), F::frame())['state'];
        $missing = F::frame('2026-10-19T13:50:00Z');
        $missing['symbols']['DEMO']['quote'] = null;
        $unknown = $this->advance($held, $missing);
        $this->assertNull($unknown['state']['last_equity']);
        $stop = $this->advance($unknown['state'], F::frame('2026-10-19T13:55:00Z', ['bid' => '80', 'ask' => '80.10']));
        $this->assertSame([], $stop['state']['positions']);
    }

    public function test_order_and_capacity_limits_are_per_book_with_one_claim_per_slot_and_exits_after_budget(): void
    {
        $b = $this->opening();
        $a = $this->advance($b, F::frame(symbols: ['AAA', 'BBB']));
        $this->assertCount(1, $a['state']['positions']);
        $frame = F::frame('2026-10-19T13:50:00Z', symbols: ['AAA', 'BBB']);
        $limited = $this->advance($a['state'], $frame, false, ['max_orders_per_session' => 1]);
        $this->assertCount(1, $limited['state']['positions']);
        $exit = $this->advance($limited['state'], F::frame('2026-10-19T13:55:00Z', ['bid' => '70', 'ask' => '70.10'], symbols: ['AAA', 'BBB']), false, ['max_orders_per_session' => 1]);
        $this->assertSame([], $exit['state']['positions']);
        $this->assertSame(2, $exit['state']['session']['claims']);
        $this->assertTrue($exit['state']['session']['loss_paused'] || $exit['state']['closed_trades'] === 1);
        $cap = $this->advance($a['state'], $frame, false, ['max_open_positions' => 1]);
        $this->assertCount(1, $cap['state']['positions']);
    }

    public function test_removed_members_keep_exits_and_unknown_earnings_never_allow_new_entry(): void
    {
        $book = $this->advance($this->opening(), F::frame())['state'];
        $frame = F::frame('2026-10-19T13:50:00Z', ['bid' => '80', 'ask' => '80.10']);
        $frame['nominees'] = [];
        $this->assertSame([], $this->advance($book, $frame)['state']['positions']);
        $frame = F::frame();
        $frame['symbols']['DEMO']['entry_earnings'] = ['status' => 'unavailable'];
        $this->assertSame([], $this->advance($this->opening(), $frame)['state']['positions']);
    }

    public function test_dividend_receivable_payment_and_exact_split_are_idempotent_and_conserve_cash_shares(): void
    {
        $b = $this->advance($this->opening(), F::frame())['state'];
        $quantity = $b['positions']['DEMO']['quantity'];
        $cash = $b['cash'];
        $frame = F::frame('2026-10-20T13:30:05Z');
        $frame['symbols']['DEMO']['actions'] = [Actions::dividend()];
        $entitled = $this->advance($b, $frame);
        $this->assertSame($cash, $entitled['state']['cash']);
        $this->assertCount(1, $entitled['state']['actions']);
        $pay = F::frame('2026-10-22T13:30:05Z');
        $pay['symbols']['DEMO']['actions'] = [Actions::dividend()];
        $paid = $this->advance($entitled['state'], $pay);
        $expected = Decimal::from($cash)->plus(Decimal::from($quantity)->multipliedBy(Decimal::from('0.25')));
        $this->assertSame(0, $expected->compareTo(Decimal::from($paid['state']['cash'])));
        $pay['at'] = '2026-10-22T13:30:06.000000Z';
        $this->assertSame($paid['state']['cash'], $this->advance($paid['state'], $pay)['state']['cash']);
        $split = F::frame('2026-10-20T13:30:05Z', ['bid' => '50.05', 'ask' => '50.10']);
        $split['symbols']['DEMO']['actions'] = [Actions::event()];
        $adjusted = $this->advance($b, $split);
        $this->assertSame(0, Decimal::from($quantity)->multipliedBy(Decimal::from('2'))->compareTo(Decimal::from($adjusted['state']['positions']['DEMO']['quantity'])));
        $this->assertSame($cash, $adjusted['state']['cash']);
        $this->assertSame([], $adjusted['state']['action_blocks']);
    }

    public function test_unsupported_actions_and_fractional_precision_freeze_levels_instead_of_guessing(): void
    {
        $b = $this->advance($this->opening(), F::frame())['state'];
        $frame = F::frame('2026-10-20T13:30:05Z', ['bid' => '50', 'ask' => '50.1']);
        $frame['symbols']['DEMO']['actions'] = [Actions::event(['type' => 'mergers'])];
        $blocked = $this->advance($b, $frame);
        $this->assertNotEmpty($blocked['state']['action_blocks']);
        $this->assertNull($blocked['state']['last_equity']);
        $this->assertSame($b['positions']['DEMO']['quantity'], $blocked['state']['positions']['DEMO']['quantity']);
    }

    public function test_accounting_verifier_rejects_cash_or_quantity_corruption(): void
    {
        $b = ForwardPaperBook::initial('500');
        $after = $b;
        $after['cash'] = '501';
        $this->expectException(\LogicException::class);
        app(ForwardPaperAccounting::class)->verify($b, $after, []);
    }

    public function test_exit_latches_before_the_claim_window_and_survives_a_price_recovery(): void
    {
        $b = $this->advance($this->opening(), F::frame())['state'];
        $stop = $this->advance($b, F::frame('2026-10-19T13:46:00Z', ['bid' => '80', 'ask' => '80.10']));
        $this->assertNotNull($stop['state']['positions']['DEMO']['latched_exit_signal_id']);
        $this->assertSame('one_claim_per_five_minute_slot', $stop['reasons']['DEMO']);
        $recovered = $this->advance($stop['state'], F::frame('2026-10-19T13:50:00Z'));
        $this->assertSame([], $recovered['state']['positions']);
        $this->assertSame('exit_remains_pending', collect($recovered['events'])->firstWhere('kind', 'fill')['reason']);
    }

    public function test_outage_reconstructs_stop_levels_from_all_completed_closes_without_fabricating_fills(): void
    {
        $b = $this->advance($this->opening(), F::frame())['state'];
        $frame = F::frame('2026-10-21T13:45:00Z', profile: ['session_date' => '2026-10-20']);
        $frame['symbols']['DEMO']['completed_closes'] = [['2026-10-19', '120'], ['2026-10-20', '101']];
        $frame['symbols']['DEMO']['sessions_held'] = 2;
        $frame['gap'] = true;
        $result = $this->advance($b, $frame);
        $this->assertSame([], $result['state']['positions']);
        $this->assertSame('trailing_stop_hit', collect($result['events'])->firstWhere('kind', 'fill')['reason']);
        $this->assertSame($frame['at'], collect($result['events'])->firstWhere('kind', 'fill')['at']);
    }

    public function test_a_later_retrieval_of_an_older_book_cannot_fill_a_market_remainder(): void
    {
        $first = $this->advance($this->opening(), F::frame(quote: ['ask_size' => '0.01']));
        $old = F::frame('2026-10-19T13:45:10Z', ['source_at' => '2026-10-19T13:44:59Z']);
        $next = $this->advance($first['state'], $old);
        $this->assertSame($first['state']['positions']['DEMO']['quantity'], $next['state']['positions']['DEMO']['quantity']);
    }

    public function test_daily_loss_latches_and_missing_earnings_does_not_suppress_protective_exits(): void
    {
        $b = $this->advance($this->opening(), F::frame())['state'];
        $frame = F::frame('2026-10-19T13:50:00Z', ['bid' => '10', 'ask' => '10.10']);
        $frame['symbols']['DEMO']['exit_earnings'] = ['status' => 'unavailable'];
        $stopped = $this->advance($b, $frame);
        $this->assertTrue($stopped['state']['session']['loss_paused']);
        $this->assertSame([], $stopped['state']['positions']);
        $new = $this->advance($stopped['state'], F::frame('2026-10-19T13:55:00Z', symbols: ['OTHER']));
        $this->assertSame([], $new['state']['positions']);
    }

    public function test_day_expiry_and_final_regular_minute_valuation_preserve_actual_source_time(): void
    {
        $partial = $this->advance($this->opening(), F::frame(quote: ['ask_size' => '0.01']))['state'];
        $terminal = $this->advance($partial, F::frame('2026-10-19T19:59:10Z'));
        $this->assertNotNull($terminal['state']['session']['terminal_mark']);
        $closed = F::frame('2026-10-19T20:00:05Z');
        $closed['symbols']['DEMO']['quote'] = null;
        $result = $this->advance($terminal['state'], $closed);
        $event = collect($result['events'])->firstWhere('kind', 'session_closed');
        $this->assertSame('2026-10-19T19:59:10.000000Z', $event['closing_as_of']);
        $this->assertNotNull($event['closing_equity']);
        $this->assertNull($result['state']['last_equity']);
        $this->assertSame([], $result['state']['pending']);
        $this->assertContains('order_expired', array_column($result['events'], 'kind'));
    }
}
