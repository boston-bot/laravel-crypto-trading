<?php

namespace Tests\Feature\PredictionMarkets;

use App\Services\PredictionMarkets\KalshiBtc15mPaper;
use App\Services\PredictionMarkets\PublicResearchHttp;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class KalshiBtc15mPaperTest extends TestCase
{
    use RefreshDatabase;

    private const TICKER = 'KXBTC15M-26DEC080615-15';

    private const BASE = 'external-api.kalshi.com/trade-api/v2/';

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-08T11:05:00.250000Z'); // 599.75 s before the 11:15 close
        config(['kalshi.btc15m_paper_enabled' => true]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private static function book(array $yes, array $no): array
    {
        return ['orderbook_fp' => ['yes_dollars' => $yes, 'no_dollars' => $no]];
    }

    private static function favouriteYes(): array
    {
        // Best YES bid 0.88; best NO bid 0.10 so YES ask 0.90 (4 contracts), then 0.92 (20).
        return self::book([['0.8600', '5.00'], ['0.8800', '3.00']], [['0.0800', '20.00'], ['0.1000', '4.00']]);
    }

    private function fake(?array $book = null, array $series = [], array $market = [], int $listStatus = 200): void
    {
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake([
            self::BASE.'markets/'.self::TICKER.'/orderbook' => Http::response($book ?? self::favouriteYes()),
            self::BASE.'markets/'.self::TICKER => Http::response(['market' => $market + ['ticker' => self::TICKER,
                'status' => 'finalized', 'result' => 'yes', 'expiration_value' => '47610.12']]),
            self::BASE.'series/KXBTC15M' => Http::response(['series' => $series + ['ticker' => 'KXBTC15M',
                'fee_type' => 'quadratic', 'fee_multiplier' => 1]]),
            self::BASE.'markets?*' => Http::response(['markets' => [['ticker' => self::TICKER, 'status' => 'active',
                'close_time' => '2026-12-08T11:15:00Z']], 'cursor' => ''], $listStatus),
        ]);
    }

    private function decision(): object
    {
        return DB::table('pm_btc15m_paper_decisions')->sole();
    }

    public function test_disabled_makes_no_request_and_records_nothing(): void
    {
        config(['kalshi.btc15m_paper_enabled' => false]);
        $this->fake();
        $this->assertSame(['status' => 'disabled'], app(KalshiBtc15mPaper::class)->run());
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('pm_btc15m_paper_decisions')->count());
    }

    public function test_favourite_yes_buys_yes_at_the_displayed_ask_with_exact_fees_and_depth(): void
    {
        $this->fake();
        $result = app(KalshiBtc15mPaper::class)->run();
        $this->assertSame('complete', $result['status']);
        $this->assertSame(0, $result['orders_placed']);
        $d = $this->decision();
        $this->assertSame(['trade', 'yes'], [$d->status, $d->side]);
        $this->assertSame('599.75', $this->plain($d->seconds_before_close));
        $this->assertSame(['0.88', '0.9', '0.89'], [$this->plain($d->yes_bid), $this->plain($d->yes_ask), $this->plain($d->mid)]);
        $this->assertSame(['0.9', '4'], [$this->plain($d->price), $this->plain($d->top_quantity)]);
        $this->assertSame('0.0063', $this->plain($d->fee_per_contract));
        $this->assertSame('0.01', $this->plain($d->fee_rounded_single_fill)); // Kalshi rounds the single fill up to a cent
        // 10 contracts: 4 at 0.90 and 6 at 0.92; 100 contracts: only 24 displayed.
        $this->assertSame(['10', '0.912', '0.0056112'], [$this->plain($d->fill_10_quantity), $this->plain($d->fill_10_avg_price), $this->plain($d->fill_10_fee_per_contract)]);
        $this->assertSame(['24', '0.916666666667'], [$this->plain($d->fill_100_quantity), $this->plain($d->fill_100_avg_price)]);
        $this->assertSame(['0.88', '3'], array_map(fn ($v) => $this->plain($v), json_decode($d->book_top, true)['yes_bids'][0]));
        Http::assertSent(fn ($r) => $r->method() === 'GET' && ! $r->hasHeader('Authorization') && ! $r->hasHeader('KALSHI-ACCESS-KEY'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'series_ticker=KXBTC15M') && str_contains($r->url(), 'status=open'));
    }

    public function test_long_shot_yes_buys_no_against_resting_yes_bids(): void
    {
        // Best YES bid 0.10 (7 contracts), best NO bid 0.88 so YES ask 0.12; mid 0.11.
        $this->fake(self::book([['0.0900', '50.00'], ['0.1000', '7.00']], [['0.8800', '9.00']]));
        app(KalshiBtc15mPaper::class)->run();
        $d = $this->decision();
        $this->assertSame(['trade', 'no', '0.9', '7'], [$d->status, $d->side, $this->plain($d->price), $this->plain($d->top_quantity)]);
        $this->assertSame('0.11', $this->plain($d->mid));
        $this->assertSame(['10', '0.903'], [$this->plain($d->fill_10_quantity), $this->plain($d->fill_10_avg_price)]);
    }

    public function test_cut_offs_are_inclusive_and_the_middle_is_skipped(): void
    {
        $this->fake(self::book([['0.8400', '1.00']], [['0.1400', '1.00']])); // mid exactly 0.85
        app(KalshiBtc15mPaper::class)->run();
        $this->assertSame(['trade', 'yes'], [$this->decision()->status, $this->decision()->side]);

        DB::table('pm_btc15m_paper_decisions')->delete();
        $this->fake(self::book([['0.8300', '1.00']], [['0.1500', '1.00']])); // mid 0.84
        app(KalshiBtc15mPaper::class)->run();
        $this->assertSame(['no_trade', 'MID_BETWEEN_CUTOFFS', null], [$this->decision()->status, $this->decision()->reason, $this->decision()->side]);
    }

    public function test_one_sided_crossed_thin_and_unreviewed_fee_books_never_trade(): void
    {
        $cases = [
            ['no_quote', 'BOOK_ONE_SIDED', self::book([['0.9000', '5.00']], []), []],
            ['no_quote', 'BOOK_CROSSED_OR_LOCKED', self::book([['0.9000', '5.00']], [['0.1000', '5.00']]), []],
            ['no_fill', 'TOP_LEVEL_BELOW_ONE_CONTRACT', self::book([['0.8800', '3.00']], [['0.1000', '0.50']]), []],
            ['unusable', 'FEE_TERMS_UNREVIEWED', self::favouriteYes(), ['fee_type' => 'flat']],
            ['unusable', 'BOOK_MALFORMED', self::book([['0.8800', '3.00'], ['0.8700', '1.00']], [['0.1000', '4.00']]), []],
        ];
        foreach ($cases as [$status, $reason, $book, $series]) {
            DB::table('pm_btc15m_paper_decisions')->delete();
            $this->fake($book, $series);
            app(KalshiBtc15mPaper::class)->run();
            $this->assertSame([$status, $reason], [$this->decision()->status, $this->decision()->reason]);
        }
    }

    public function test_reads_outside_the_window_wait_or_are_recorded_as_missed_and_never_back_filled(): void
    {
        CarbonImmutable::setTestNow('2026-12-08T11:04:59.000000Z'); // 601 s: too early
        $this->fake();
        app(KalshiBtc15mPaper::class)->run();
        $this->assertSame(0, DB::table('pm_btc15m_paper_decisions')->count());
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/orderbook'));

        CarbonImmutable::setTestNow('2026-12-08T11:10:00.000000Z'); // 300 s: too late
        app(KalshiBtc15mPaper::class)->run();
        $this->assertSame(['missed', 'NO_READ_IN_DECISION_WINDOW'], [$this->decision()->status, $this->decision()->reason]);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/orderbook'));
    }

    public function test_repeat_runs_are_idempotent_and_settlement_uses_the_final_result(): void
    {
        $this->fake();
        $paper = app(KalshiBtc15mPaper::class);
        $paper->run();
        $paper->run();
        $this->assertSame(1, DB::table('pm_btc15m_paper_decisions')->count());
        Http::assertSentCount(4); // list, series, book; then list only

        CarbonImmutable::setTestNow('2026-12-08T11:15:10Z'); // too soon after close
        $this->assertSame(0, $paper->settle()['settled']);
        CarbonImmutable::setTestNow('2026-12-08T11:20:00Z');
        $this->fake(market: ['status' => 'closed', 'result' => '']);
        $this->assertSame(0, $paper->settle()['settled']);
        $this->fake();
        $this->assertSame(1, $paper->settle()['settled']);
        $this->assertSame(0, $paper->settle()['settled']);
        $s = DB::table('pm_btc15m_paper_settlements')->sole();
        $this->assertSame(['yes', 1], [$s->result, (int) $s->win]);
        $this->assertSame('0.0937', $this->plain($s->net_per_contract));
        $this->assertSame('0.0823888', $this->plain($s->net_10_per_contract));

        $report = $paper->report();
        $this->assertSame([1, 1, '0.09370000'], [$report['settled_trades'], $report['wins'], $report['mean_net_per_contract']]);
        $this->assertSame('not_taken_here', $report['verdict']);
        $this->assertFalse($report['evaluation_due']);
    }

    public function test_provider_failure_records_nothing_so_a_later_run_can_still_decide(): void
    {
        $this->fake(listStatus: 429);
        $result = app(KalshiBtc15mPaper::class)->run();
        $this->assertSame(['partial', 'PROVIDER_RATE_LIMITED'], [$result['status'], $result['capture']['reason']]);
        $this->assertSame(0, DB::table('pm_btc15m_paper_decisions')->count());
        // The scheduled run appends this one line to its log, so a failure that stores no row is still visible.
        $this->artisan('kalshi:btc15m-paper', ['action' => 'run'])
            ->expectsOutputToContain('{"at":"2026-12-08T11:05:00.250000Z","status":"partial","rule_version":"kalshi_btc15m_l10_v1","capture":{"status":"failed","reason":"PROVIDER_RATE_LIMITED"')
            ->assertFailed();
    }

    public function test_public_routes_accept_only_btc15m_tickers_and_fixed_queries(): void
    {
        $http = app(PublicResearchHttp::class);
        Http::swap((new Factory)->preventStrayRequests());
        foreach ([['kalshi_btc15m_book', ['ticker' => 'KXCPI-26NOV-T0.2']], ['kalshi_btc15m_market', ['ticker' => self::TICKER.'/../x']],
            ['kalshi_btc15m_book', ['ticker' => self::TICKER, 'depth' => 5]], ['kalshi_btc15m_open', ['status' => 'settled']],
            ['kalshi_btc15m_series', ['x' => 1]]] as [$resource, $query]) {
            try {
                $http->get($resource, $query);
                $this->fail('Accepted '.$resource);
            } catch (RuntimeException $e) {
                $this->assertContains($e->getMessage(), ['Invalid BTC 15-minute ticker.', 'Unsupported BTC 15-minute query.']);
            }
        }
        Http::assertNothingSent();
    }

    private function plain(mixed $value): string
    {
        $s = (string) $value;

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }
}
