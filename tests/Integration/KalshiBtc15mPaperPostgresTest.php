<?php

namespace Tests\Integration;

use App\Services\PredictionMarkets\KalshiBtc15mPaper;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KalshiBtc15mPaperPostgresTest extends TestCase
{
    use DatabaseTransactions;

    private const TICKER = 'KXBTC15M-26DEC080615-15';

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql_test') {
            $this->markTestSkipped('Dedicated PostgreSQL fixture required.');
        }
        parent::setUp();
        $this->artisan('migrate', ['--database' => 'pgsql_test', '--force' => true])->assertSuccessful();
        CarbonImmutable::setTestNow('2026-12-08T11:05:00.250000Z');
        config(['kalshi.btc15m_paper_enabled' => true]);
        Http::swap((new Factory)->preventStrayRequests());
        $base = 'external-api.kalshi.com/trade-api/v2/';
        Http::fake([
            $base.'markets/'.self::TICKER.'/orderbook' => Http::response(['orderbook_fp' => [
                'yes_dollars' => [['0.8600', '5.00'], ['0.8800', '3.00']], 'no_dollars' => [['0.0800', '20.00'], ['0.1000', '4.00']]]]),
            $base.'markets/'.self::TICKER => Http::response(['market' => ['ticker' => self::TICKER, 'status' => 'finalized', 'result' => 'no']]),
            $base.'series/KXBTC15M' => Http::response(['series' => ['ticker' => 'KXBTC15M', 'fee_type' => 'quadratic', 'fee_multiplier' => 1]]),
            $base.'markets?*' => Http::response(['markets' => [['ticker' => self::TICKER, 'close_time' => '2026-12-08T11:15:00Z']]]),
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_tables_land_in_the_application_schema_with_exact_decimals_and_microseconds(): void
    {
        foreach (['pm_btc15m_paper_decisions', 'pm_btc15m_paper_settlements'] as $table) {
            $this->assertNotNull(DB::selectOne("SELECT tablename FROM pg_tables WHERE schemaname = 'mcp_trading' AND tablename = ?", [$table]), $table);
        }
        $paper = app(KalshiBtc15mPaper::class);
        $paper->run();
        $d = DB::table('pm_btc15m_paper_decisions')->sole();
        $this->assertSame(['0.006300000000', '0.005611200000', '0.916666666667', '0.89000'],
            [$d->fee_per_contract, $d->fill_10_fee_per_contract, $d->fill_100_avg_price, $d->mid]);
        $this->assertSame('2026-12-08 11:05:00.250000', CarbonImmutable::parse($d->retrieved_at)->utc()->format('Y-m-d H:i:s.u'));

        CarbonImmutable::setTestNow('2026-12-08T11:20:00Z');
        $paper->settle();
        // Bought YES at 0.90 and the market settled NO: lose the price plus the fee.
        $this->assertSame('-0.906300000000', DB::table('pm_btc15m_paper_settlements')->value('net_per_contract'));
    }

    public function test_history_is_append_only_and_constraints_reject_impossible_rows(): void
    {
        app(KalshiBtc15mPaper::class)->run();
        $id = DB::table('pm_btc15m_paper_decisions')->value('id');
        foreach ([fn () => DB::table('pm_btc15m_paper_decisions')->where('id', $id)->update(['side' => 'no']),
            fn () => DB::table('pm_btc15m_paper_decisions')->where('id', $id)->delete()] as $mutation) {
            $this->assertRejected($mutation);
        }
        $row = (array) DB::table('pm_btc15m_paper_decisions')->sole();
        unset($row['id']);
        $this->assertSame(0, DB::table('pm_btc15m_paper_decisions')->insertOrIgnore($row));
        $this->assertRejected(fn () => DB::table('pm_btc15m_paper_decisions')->insert(['ticker' => 'KXBTC15M-26DEC080630-30', 'status' => 'trade', 'side' => null] + $row));
        $this->assertRejected(fn () => DB::table('pm_btc15m_paper_decisions')->insert(['ticker' => 'KXBTC15M-26DEC080645-45', 'status' => 'filled'] + $row));
    }

    private function assertRejected(callable $mutation): void
    {
        DB::beginTransaction();
        try {
            $mutation();
            $this->fail('Mutation was accepted.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        } finally {
            DB::rollBack();
        }
    }
}
