<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\User;
use App\Services\PredictionMarkets\FixturePaper;
use App\Services\PredictionMarkets\FixturePaperDemo;
use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class PaperTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private FixturePaper $paper;

    private int $account;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-06T18:10:00Z');
        config(['prediction_markets.enabled' => true, 'prediction_markets.paper_enabled' => true]);
        $this->actor = User::factory()->create();
        config(['mcp.operator_emails' => [$this->actor->email]]);
        $this->paper = app(FixturePaper::class);
        $this->account = $this->paper->create($this->actor, (string) Str::uuid(), $this->at(0));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function at(int $seconds): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-06T18:00:00Z')->addSeconds($seconds);
    }

    private function reserve(string $quantity = '3', string $limit = '0.56', string $scenario = 'synthetic_cpi_1', string $side = 'yes', string $intent = 'open', int $at = 0): int
    {
        return $this->paper->reserve($this->actor, $this->account, (string) Str::uuid(), $scenario, $side, $intent, $quantity, $limit, $this->at($at))['order_id'];
    }

    private function book(int $seconds, string $ask = '0.54', string $size = '1', string $scenario = 'synthetic_cpi_1', string $bid = '0.53'): int
    {
        return $this->paper->book($this->actor, $this->account, 'book:'.$scenario.':'.$seconds, $this->rawBook($seconds, $ask, $size, $scenario, $bid), $this->at($seconds))['book_id'];
    }

    private function rawBook(int $seconds, string $ask = '0.54', string $size = '1', string $scenario = 'synthetic_cpi_1', string $bid = '0.53'): array
    {
        return ['origin' => 'synthetic_fixture', 'scenario' => $scenario, 'source_at' => $this->at($seconds)->format('Y-m-d\TH:i:s\Z'),
            'retrieved_at' => $this->at($seconds)->format('Y-m-d\TH:i:s\Z'),
            'yes' => ['bids' => [[$bid, '100']], 'asks' => [[$ask, $size]]],
            'no' => ['bids' => [['0.05', '100']], 'asks' => [['0.10', $size]]]];
    }

    private function report(int $at = 60): array
    {
        return $this->paper->report($this->actor, $this->account, $this->at($at));
    }

    private function decimal(string $expected, string $actual): void
    {
        $this->assertSame(0, Decimal::from($expected)->compareTo(Decimal::from($actual)));
    }

    private function refuse(callable $action, string $reason): void
    {
        try {
            $action();
            $this->fail('Unsafe simulation operation accepted');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($reason, $e->getMessage());
        }
    }

    public function test_partial_later_fills_expiry_settlement_and_balanced_accounting_are_idempotent(): void
    {
        $order = $this->reserve();
        $this->decimal('1.74', $this->report(0)['balances']['reserved']);
        $same = $this->book(0);
        $this->assertSame(0, $this->paper->process($this->actor, $this->account, $same, $this->at(0))['fill_count']);
        $later = $this->book(1);
        $this->assertSame(1, $this->paper->process($this->actor, $this->account, $later, $this->at(1))['fill_count']);
        $this->assertSame(0, $this->paper->process($this->actor, $this->account, $later, $this->at(1))['fill_count']);
        $second = $this->book(2, '0.55');
        $this->paper->process($this->actor, $this->account, $second, $this->at(2));
        $this->decimal('0.58', $this->report(2)['balances']['reserved']);
        $this->paper->expire($this->actor, $this->account, $this->at(30));
        $this->assertSame('expire', $this->report(30)['orders'][0]['status']);
        $this->decimal('0', $this->report(30)['balances']['reserved']);
        $this->paper->settle($this->actor, $this->account, 'synthetic_cpi_1', 1, 'yes', $this->at(31));
        $first = $this->report(31);
        $this->paper->settle($this->actor, $this->account, 'synthetic_cpi_1', 1, 'yes', $this->at(31));
        $this->assertSame($first, $this->report(31));
        $this->decimal('100.85', $first['balances']['cash']);
        $this->decimal('0.04', $first['balances']['fees']);
        $this->decimal('0.85', $first['realized_net']);
        $this->decimal('100.85', $first['valuation']['nav']);
        $this->assertSame([], $first['reconciliation_errors']);
        $this->assertDatabaseCount('pm_paper_fills', 2);
        $this->assertDatabaseCount('mcp_execution_intents', 0);
        $this->assertDatabaseCount('mcp_paper_sim_orders', 0);
        Http::assertNothingSent();
    }

    public function test_retries_do_not_recredit_cash_change_terms_or_replay_liquidity(): void
    {
        $request = (string) Str::uuid();
        $id = $this->paper->create($this->actor, $request, $this->at(0));
        $this->assertSame($id, $this->paper->create($this->actor, $request, $this->at(0)));
        $this->decimal('100', $this->paper->report($this->actor, $id, $this->at(0))['balances']['cash']);
        $key = (string) Str::uuid();
        $first = $this->paper->reserve($this->actor, $id, $key, 'synthetic_cpi_1', 'yes', 'open', '1', '0.56', $this->at(0));
        $this->assertSame($first['order_id'], $this->paper->reserve($this->actor, $id, $key, 'synthetic_cpi_1', 'yes', 'open', '1', '0.56', $this->at(0))['order_id']);
        $this->refuse(fn () => $this->paper->reserve($this->actor, $id, $key, 'synthetic_cpi_1', 'yes', 'open', '2', '0.56', $this->at(0)), 'IDEMPOTENCY');
        $this->reserve('1');
        $this->reserve('1');
        $book = $this->book(1);
        $this->assertSame($book, $this->paper->book($this->actor, $this->account, 'renamed', $this->rawBook(1), $this->at(1))['book_id']);
        $this->assertSame(1, $this->paper->process($this->actor, $this->account, $book, $this->at(1))['fill_count']);
        $this->decimal('1', $this->report(1)['positions'][0]['quantity']);
    }

    public function test_event_group_and_total_limits_include_all_outstanding_reservations(): void
    {
        $this->reserve();
        $this->refuse(fn () => $this->reserve('1'), 'event_loss_pct');
        $this->reserve('3', '0.56', 'synthetic_cpi_2');
        $this->refuse(fn () => $this->reserve('3', '0.56', 'synthetic_cpi_3'), 'group_loss_pct');
        foreach ([4, 5, 7, 8, 10, 11] as $i) {
            $this->reserve('3', '0.56', 'synthetic_cpi_'.$i);
        }
        $this->refuse(fn () => $this->reserve('2', '0.56', 'synthetic_cpi_12'), 'total_loss_pct');
        $this->decimal('13.92', $this->report(0)['balances']['reserved']);
        $this->assertSame([], $this->report(0)['reconciliation_errors']);
    }

    public function test_close_order_reserves_holdings_uses_bid_and_realizes_costs_without_shorting(): void
    {
        $this->reserve('2');
        $this->paper->process($this->actor, $this->account, $this->book(1, '0.54', '2'), $this->at(1));
        $close = $this->reserve('2', '0.60', 'synthetic_cpi_1', 'yes', 'close', 2);
        $this->refuse(fn () => $this->reserve('1', '0.60', 'synthetic_cpi_1', 'yes', 'close', 2), 'UNRESERVED_HOLDINGS');
        $book = $this->book(3, '0.70', '2', 'synthetic_cpi_1', '0.65');
        $this->paper->process($this->actor, $this->account, $book, $this->at(3));
        $result = $this->report(3);
        $this->decimal('100.10', $result['balances']['cash']);
        $this->decimal('0.10', $result['realized_net']);
        $this->decimal('0.08', $result['balances']['fees']);
        $this->decimal('0', $result['positions'][0]['quantity']);
        $this->assertSame('filled', $result['orders'][1]['status']);
    }

    public function test_no_side_void_pending_and_versioned_corrections_preserve_history(): void
    {
        $this->reserve('3', '0.11', 'synthetic_cpi_1', 'no');
        $this->paper->process($this->actor, $this->account, $this->book(1, '0.54', '3'), $this->at(1));
        $this->paper->settle($this->actor, $this->account, 'synthetic_cpi_1', 1, 'pending', $this->at(2));
        $this->decimal('0', $this->report(2)['balances']['realized']);
        $this->assertNull($this->report(2)['valuation']['nav']);
        $this->refuse(fn () => $this->reserve('1', '0.11', 'synthetic_cpi_1', 'no', 'open', 2), 'SETTLEMENT');
        $this->paper->settle($this->actor, $this->account, 'synthetic_cpi_1', 2, 'no', $this->at(3));
        $this->decimal('102.61', $this->report(3)['balances']['cash']);
        $this->paper->settle($this->actor, $this->account, 'synthetic_cpi_1', 3, 'yes', $this->at(4));
        $this->decimal('99.61', $this->report(4)['balances']['cash']);
        $this->paper->settle($this->actor, $this->account, 'synthetic_cpi_1', 4, 'void', $this->at(5));
        $this->decimal('99.94', $this->report(5)['balances']['cash']);
        $this->decimal('-0.06', $this->report(5)['realized_net']);
        $this->assertDatabaseCount('pm_paper_settlements', 4);
        $this->refuse(fn () => $this->paper->settle($this->actor, $this->account, 'synthetic_cpi_1', 4, 'no', $this->at(5)), 'CONFLICT');
        $this->refuse(fn () => $this->paper->settle($this->actor, $this->account, 'synthetic_cpi_1', 6, 'no', $this->at(6)), 'VERSION_GAP');
    }

    public function test_flags_scope_real_market_and_untrusted_money_boundaries(): void
    {
        $this->refuse(fn () => $this->reserve('1', '0.56', 'KXCPI-26NOV'), 'synthetic');
        $this->refuse(fn () => $this->paper->reserve($this->actor, $this->account, (string) Str::uuid(), 'synthetic_cpi_1', 'yes', 'open', 1.0, '0.56', $this->at(0)), 'quoted');
        $this->refuse(fn () => $this->reserve('1', '0.75'), 'NONPOSITIVE');
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$this->actor->email, $other->email]]);
        $this->refuse(fn () => $this->paper->report($other, $this->account, $this->at(0)), 'NOT_OWNED');
        config(['prediction_markets.paper_enabled' => false, 'prediction_markets.enabled' => false]);
        $this->refuse(fn () => $this->reserve(), 'DISABLED');
        $this->assertSame('reconciled', $this->paper->reconcile($this->actor, $this->account, $this->at(0))['status']);
        $this->assertSame('active', $this->report(0)['state']);
        Http::assertNothingSent();
    }

    public function test_stale_missing_depth_unknown_marks_and_operator_pause_do_not_guess_or_resume(): void
    {
        $this->reserve('1');
        $raw = $this->rawBook(1);
        $raw['yes']['asks'] = [];
        $book = $this->paper->book($this->actor, $this->account, 'empty', $raw, $this->at(1))['book_id'];
        $this->assertSame(0, $this->paper->process($this->actor, $this->account, $book, $this->at(1))['fill_count']);
        $book = $this->book(2);
        $this->paper->process($this->actor, $this->account, $book, $this->at(2));
        $this->assertNull($this->report(63)['valuation']['nav']);
        $this->refuse(fn () => $this->reserve('1', '0.56', 'synthetic_cpi_2', 'yes', 'open', 63), 'VALUATION_UNKNOWN');
        $this->paper->pause($this->actor, $this->account, $this->at(63));
        $this->paper->reconcile($this->actor, $this->account, $this->at(64));
        $this->assertSame('paused', $this->report(64)['state']);
        $this->refuse(fn () => $this->reserve('1', '0.56', 'synthetic_cpi_2', 'yes', 'open', 64), 'ACCOUNT_PAUSED');
        config(['prediction_markets.paper_enabled' => false]);
        $this->paper->settle($this->actor, $this->account, 'synthetic_cpi_1', 1, 'yes', $this->at(65));
        $this->assertSame('paused', $this->report(65)['state']);
    }

    public function test_demo_and_authenticated_history_preserve_research_refusal_and_do_not_recredit(): void
    {
        $key = (string) Str::uuid();
        $demo = app(FixturePaperDemo::class);
        $first = $demo->run($this->actor, $key);
        $this->assertFalse($first['context']['research_eligible_for_paper']);
        $this->decimal('100.85', $first['paper']['balances']['cash']);
        $count = DB::table('pm_paper_journals')->count();
        $this->assertSame($first, $demo->run($this->actor, $key));
        $this->assertSame($count, DB::table('pm_paper_journals')->count());
        $url = '/mcp/prediction-paper/'.$first['paper']['account_id'];
        $this->get($url)->assertRedirect('/login');
        $this->actingAs($this->actor)->get($url)->assertOk()->assertSee('SYNTHETIC FIXTURE / PAPER ONLY')
            ->assertSee('Immutable accounting history')->assertDontSee('Enable automatic trading');
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$other->email, $this->actor->email]]);
        $this->actingAs($other)->get($url)->assertNotFound();
        config(['prediction_markets.enabled' => false, 'prediction_markets.paper_enabled' => false]);
        $this->actingAs($this->actor)->get($url)->assertOk();
        $this->artisan('prediction:paper', ['action' => 'status', '--actor' => $this->actor->id, '--account' => $first['paper']['account_id']])->assertSuccessful();
        $this->artisan('prediction:paper', ['action' => 'demo', '--fixture' => true, '--actor' => $this->actor->id, '--request' => (string) Str::uuid()])->assertFailed();
        Http::assertNothingSent();
    }

    public function test_drawdown_pauses_and_releases_entries_but_allows_risk_reducing_exit(): void
    {
        config(['prediction_markets.paper_drawdown_pct' => '1']);
        $this->account = $this->paper->create($this->actor, (string) Str::uuid(), $this->at(0));
        $this->reserve();
        $this->paper->process($this->actor, $this->account, $this->book(1, '0.54', '3'), $this->at(1));
        $this->reserve('1', '0.56', 'synthetic_cpi_2', 'yes', 'open', 1);
        $this->book(2, '0.54', '3', 'synthetic_cpi_1', '0.10');
        $r = $this->report(2);
        $this->assertSame('paused', $r['state']);
        $this->assertSame('DRAWDOWN_LIMIT', $r['pause_reason']);
        $this->decimal('0', $r['balances']['reserved']);
        $this->reserve('3', '0.07', 'synthetic_cpi_1', 'yes', 'close', 3);
        $this->paper->process($this->actor, $this->account, $this->book(4, '0.54', '3', 'synthetic_cpi_1', '0.10'), $this->at(4));
        $r = $this->report(4);
        $this->assertSame('paused', $r['state']);
        $this->decimal('0', $r['positions'][0]['quantity']);
        $this->assertSame([], $r['reconciliation_errors']);
    }

    public function test_unfunded_correction_is_recorded_pauses_and_never_overdraws_cash(): void
    {
        config(['prediction_markets.paper_starting_cash' => '1', 'prediction_markets.paper_event_loss_pct' => '20',
            'prediction_markets.paper_group_loss_pct' => '50', 'prediction_markets.paper_total_loss_pct' => '100', 'prediction_markets.paper_drawdown_pct' => '50']);
        $this->account = $this->paper->create($this->actor, (string) Str::uuid(), $this->at(0));
        $this->reserve('1', '0.11', 'synthetic_cpi_1', 'no');
        $this->paper->process($this->actor, $this->account, $this->book(1, '0.54', '1'), $this->at(1));
        $this->paper->settle($this->actor, $this->account, 'synthetic_cpi_1', 1, 'no', $this->at(2));
        foreach ([2, 3, 4, 5, 6, 7, 8] as $i) {
            $this->reserve('1', '0.11', 'synthetic_cpi_'.$i, 'no', 'open', 2);
        }
        $result = $this->paper->settle($this->actor, $this->account, 'synthetic_cpi_1', 2, 'yes', $this->at(3));
        $this->assertSame('pending_review', $result['status']);
        $this->assertDatabaseCount('pm_paper_settlements', 1);
        $this->assertDatabaseHas('pm_paper_journals', ['account_id' => $this->account, 'kind' => 'correction_pending']);
        $this->decimal('1.87', $this->report(3)['balances']['cash']);
        $this->paper->settle($this->actor, $this->account, 'synthetic_cpi_1', 2, 'yes', $this->at(4));
        $this->decimal('0.87', $this->report(4)['balances']['cash']);
        $this->assertSame('paused', $this->report(4)['state']);
        $this->assertSame([], $this->report(4)['reconciliation_errors']);
    }

    public function test_transaction_rollback_and_restart_reprocess_the_same_book_exactly_once(): void
    {
        $this->reserve('1');
        $book = $this->book(1);
        DB::beginTransaction();
        try {
            $this->paper->process($this->actor, $this->account, $book, $this->at(1));
            $this->assertDatabaseCount('pm_paper_fills', 1);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('pm_paper_fills', 0);
        $fresh = new FixturePaper;
        $this->assertSame(1, $fresh->process($this->actor, $this->account, $book, $this->at(1))['fill_count']);
        $this->assertSame(0, $fresh->process($this->actor, $this->account, $book, $this->at(1))['fill_count']);
        $this->assertSame([], $this->report(1)['reconciliation_errors']);
    }

    public function test_cancel_releases_only_unfilled_cash_and_consumed_bid_depth_cannot_mark_twice(): void
    {
        $order = $this->reserve('3');
        $this->paper->process($this->actor, $this->account, $this->book(1, '0.54', '2'), $this->at(1));
        config(['prediction_markets.paper_enabled' => false]);
        $this->paper->cancel($this->actor, $this->account, $order, $this->at(2));
        $this->decimal('0', $this->report(2)['balances']['reserved']);
        $this->decimal('98.86', $this->report(2)['balances']['cash']);
        $this->decimal('2', $this->report(2)['positions'][0]['quantity']);
        config(['prediction_markets.paper_enabled' => true]);
        $this->reserve('1', '0.50', 'synthetic_cpi_1', 'yes', 'close', 2);
        $raw = $this->rawBook(3, '0.60', '1');
        $raw['yes']['bids'] = [['0.53', '1']];
        $book = $this->paper->book($this->actor, $this->account, 'thin-bid', $raw, $this->at(3))['book_id'];
        $this->paper->process($this->actor, $this->account, $book, $this->at(3));
        $this->assertSame([], $this->report(3)['reconciliation_errors']);
        $this->decimal('1', $this->report(3)['positions'][0]['quantity']);
        $this->assertNull($this->report(3)['valuation']['nav']);
        $this->assertSame('MARK_DEPTH_MISSING', $this->report(3)['valuation']['reason']);
    }

    public function test_future_sources_missing_depth_and_floats_are_rejected_before_storage(): void
    {
        $cases = [$this->rawBook(1), $this->rawBook(1), $this->rawBook(1), $this->rawBook(1)];
        $cases[0]['source_at'] = '2026-12-06T18:00:03Z';
        unset($cases[1]['yes']['asks']);
        $cases[2]['yes']['asks'] = [[0.54, '1']];
        $cases[3]['origin'] = 'kalshi';
        foreach ($cases as $i => $book) {
            try {
                $this->paper->book($this->actor, $this->account, 'invalid:'.$i, $book, $this->at(1));
                $this->fail('Invalid fixture accepted');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertDatabaseCount('pm_paper_books', 0);
        $this->assertSame([], $this->report(1)['reconciliation_errors']);
    }

    public function test_ledger_mismatch_latches_pause_and_cannot_create_money_movements(): void
    {
        // Simulate a damaged/imported row using the test database; updates/deletes are disallowed in PostgreSQL.
        $journal = DB::table('pm_paper_journals')->where('account_id', $this->account)->value('id');
        DB::table('pm_paper_entries')->insert(['journal_id' => $journal, 'ledger_account' => 'fees', 'amount' => '1']);
        $before = DB::table('pm_paper_entries')->count();
        $this->assertSame('paused', $this->paper->reconcile($this->actor, $this->account, $this->at(0))['status']);
        $this->assertSame($before, DB::table('pm_paper_entries')->count());
        $this->assertContains('UNBALANCED_JOURNAL', $this->report(0)['reconciliation_errors']);
        $this->assertSame('LEDGER_MISMATCH', $this->report(0)['pause_reason']);
    }
}
