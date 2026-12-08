<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\User;
use App\Services\PredictionMarkets\FixtureMarketDataProvider;
use App\Services\PredictionMarkets\KalshiCpiMarketDataProvider;
use App\Services\PredictionMarkets\KalshiResearchBook;
use App\Services\PredictionMarkets\MarketDataObservation;
use App\Services\PredictionMarkets\MarketIngestion;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\KalshiMarketDataFixture as Fixture;
use Tests\TestCase;

class MarketDataObservationTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-06T18:00:10.123456Z');
        $this->actor = User::factory()->create(['email' => 'operator@example.test']);
        config(['mcp.operator_emails' => [$this->actor->email], 'prediction_markets.enabled' => true,
            'prediction_markets.market_observations_enabled' => true]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function snapshots(): array
    {
        Http::fake(['external-api.kalshi.com/trade-api/v2/markets?*' => Http::response([
            'markets' => [Fixture::market(), Fixture::market('0.3')], 'cursor' => '',
        ])]);
        app(MarketIngestion::class)->ingest($this->actor, app(KalshiCpiMarketDataProvider::class));

        return DB::table('pm_snapshots')->orderBy('id')->pluck('id')->all();
    }

    private function fakeReads(?array $books = null, ?array $series = null): void
    {
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake([
            'external-api.kalshi.com/trade-api/v2/markets/orderbooks?*' => Http::response(['orderbooks' => $books ?? [Fixture::book(), Fixture::book('0.3')]]),
            'external-api.kalshi.com/trade-api/v2/series/KXCPI' => Http::response($series ?? Fixture::series()),
        ]);
    }

    public function test_batched_exact_depth_provenance_and_idempotent_request_never_grant_eligibility(): void
    {
        $ids = $this->snapshots();
        $this->fakeReads();
        $request = (string) Str::uuid();
        $service = app(MarketDataObservation::class);
        $result = $service->collect($this->actor, $request, $ids);
        $this->assertSame('completed', $result['status']);
        $this->assertSame($result, $service->collect($this->actor, strtoupper($request), array_reverse($ids)));
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'tickers=KXCPI-26NOV-T0.2&tickers=KXCPI-26NOV-T0.3')
            && $r->method() === 'GET' && ! $r->hasHeader('Authorization') && ! $r->hasHeader('KALSHI-ACCESS-KEY'));
        $this->assertSame('1.25000000', $result['series']['fee_multiplier']);
        $this->assertFalse($result['series']['fee_applicability_verified']);
        $this->assertSame('2026-12-06T18:00:10.123456Z', $result['provenance']['books']['retrieved_at']);
        $this->assertSame(hash('sha256', json_encode(['orderbooks' => [Fixture::book(), Fixture::book('0.3')]])), $result['provenance']['books']['raw_hash']);
        foreach ($result['observations'] as $row) {
            $this->assertSame(['price' => '0.5500', 'quantity' => '3.75'], $row['book']['depth']['yes']['asks'][0]);
            $this->assertSame(['price' => '0.5700', 'quantity' => '9.00'], $row['book']['depth']['yes']['asks'][1]);
            $this->assertSame(['price' => '0.4700', 'quantity' => '100.00'], $row['book']['depth']['no']['asks'][0]);
            $this->assertSame('0.5300', $row['book']['depth']['yes']['bids'][0]['price']);
            $this->assertNull($row['book']['source_at']);
            $this->assertFalse($row['eligible_for_paper']);
            $this->assertContains('QUOTE_SOURCE_TIME_UNKNOWN', $row['reasons']);
        }
        $this->assertDatabaseCount('pm_data_requests', 1);
        $this->assertDatabaseCount('pm_data_results', 1);
        $this->assertDatabaseCount('pm_paper_orders', 0);
        $this->assertDatabaseCount('mcp_execution_intents', 0);
        $this->assertDatabaseCount('pm_forecasts', 0);
    }

    #[DataProvider('badLevels')]
    public function test_malformed_or_unreviewed_depth_rejects_whole_batch(array $levels): void
    {
        $ids = $this->snapshots();
        $bad = Fixture::book('0.3');
        $bad['orderbook_fp']['yes_dollars'] = $levels;
        $this->fakeReads([Fixture::book(), $bad]);
        $result = app(MarketDataObservation::class)->collect($this->actor, (string) Str::uuid(), $ids);
        $this->assertSame('rejected', $result['status']);
        $this->assertArrayNotHasKey('observations', $result);
        $this->assertDatabaseCount('pm_data_results', 1);
        Http::assertSentCount(1);
    }

    public static function badLevels(): array
    {
        return [[[['0.5300', '1.00'], ['0.5100', '2.00']]], [[['0.5300', '1.00'], ['0.5300', '2.00']]],
            [[['0.5310', '1.00']]], [[['0.53', '0']]], [[['0.53', '1.001']]],
            [[['1.0000', '1']]], [[['0', '1']]], [[['0.53', '-1']]], [[['0.53', '1e5']]],
            [[['0.53']]], [[['0.56', '1']]]];
    }

    #[DataProvider('badStatuses')]
    public function test_series_failure_publishes_only_sanitized_rejection_and_never_retries(int $status): void
    {
        $ids = $this->snapshots();
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake([
            'external-api.kalshi.com/trade-api/v2/markets/orderbooks?*' => Http::response(['orderbooks' => [Fixture::book(), Fixture::book('0.3')]]),
            'external-api.kalshi.com/trade-api/v2/series/KXCPI' => Http::response('SECRET hostile upstream', $status),
        ]);
        $request = (string) Str::uuid();
        $service = app(MarketDataObservation::class);
        $result = $service->collect($this->actor, $request, $ids);
        $this->assertSame('rejected', $result['status']);
        $this->assertSame($result, $service->collect($this->actor, $request, $ids));
        $this->assertStringNotContainsString('SECRET', DB::table('pm_data_results')->sole()->payload);
        Http::assertSentCount(2);
    }

    public static function badStatuses(): array
    {
        return [[401], [403], [429], [500], [302]];
    }

    public function test_empty_books_are_retained_as_unknown_and_future_provider_fields_cannot_grant_permissions(): void
    {
        $ids = $this->snapshots();
        $empty = Fixture::book();
        $empty['orderbook_fp'] = ['yes_dollars' => [], 'no_dollars' => []];
        $empty['eligible_for_paper'] = true;
        $empty['source_at'] = '2026-12-06T18:00:10Z';
        $this->fakeReads([$empty, Fixture::book('0.3')]);
        CarbonImmutable::setTestNow('2026-12-11T18:00:00Z');
        $result = app(MarketDataObservation::class)->collect($this->actor, (string) Str::uuid(), $ids);
        $row = $result['observations'][0];
        $this->assertSame([], $row['book']['depth']['yes']['asks']);
        $this->assertContains('BOOK_EMPTY_OR_ONE_SIDED', $row['reasons']);
        $this->assertContains('DISCOVERY_SNAPSHOT_OLD', $row['reasons']);
        $this->assertContains('MARKET_CLOSED_OR_UNAVAILABLE', $row['reasons']);
        $this->assertNull($row['book']['source_at']);
        $this->assertFalse($row['eligible_for_paper']);
    }

    public function test_missing_extra_or_reordered_book_identities_are_rejected(): void
    {
        $ids = $this->snapshots();
        foreach ([[Fixture::book()], [Fixture::book('0.3'), Fixture::book()], [Fixture::book(), Fixture::book()],
            [Fixture::book(), Fixture::book('0.3'), Fixture::book('0.4')]] as $books) {
            $this->fakeReads($books);
            $this->assertSame('rejected', app(MarketDataObservation::class)->collect($this->actor, (string) Str::uuid(), $ids)['status']);
        }
    }

    public function test_changed_scope_and_interrupted_requests_cannot_be_replayed(): void
    {
        $ids = $this->snapshots();
        $this->fakeReads();
        $request = (string) Str::uuid();
        $service = app(MarketDataObservation::class);
        $service->collect($this->actor, $request, $ids);
        $prior = DB::table('pm_data_requests')->sole();
        $interruptedId = (string) Str::uuid();
        DB::table('pm_data_requests')->insert(['user_id' => $this->actor->id, 'request_id' => $interruptedId,
            'fingerprint' => $prior->fingerprint, 'inputs' => $prior->inputs, 'created_at' => $prior->created_at]);
        $this->assertSame('pending_or_interrupted', $service->collect($this->actor, $interruptedId, $ids)['status']);
        Http::assertSentCount(2);
        $this->expectException(\RuntimeException::class);
        $service->collect($this->actor, $request, [$ids[0]]);
    }

    public function test_disabled_and_dry_run_have_no_persistence_and_cli_reports_blockers(): void
    {
        $ids = $this->snapshots();
        config(['prediction_markets.market_observations_enabled' => false]);
        $service = app(MarketDataObservation::class);
        $this->assertSame(['status' => 'disabled'], $service->collect($this->actor, 'invalid', []));
        Http::assertSentCount(1); // Discovery only; disabled observations make no read.
        config(['prediction_markets.market_observations_enabled' => true]);
        $this->fakeReads();
        $this->artisan('prediction:observe', ['--actor' => $this->actor->id, '--request' => (string) Str::uuid(),
            '--snapshot' => array_map('strval', $ids), '--dry-run' => true])->expectsOutputToContain('QUOTE_SOURCE_TIME_UNKNOWN')->assertSuccessful();
        $this->assertDatabaseCount('pm_data_requests', 0);
        $this->assertDatabaseCount('pm_data_results', 0);
    }

    public function test_foreign_or_synthetic_snapshots_and_unprivileged_users_make_no_read(): void
    {
        $ids = $this->snapshots();
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$other->email]]);
        $service = app(MarketDataObservation::class);
        foreach ([[$other, $ids], [$this->actor, $ids]] as [$actor, $scope]) {
            try {
                $service->collect($actor, (string) Str::uuid(), $scope);
                $this->fail('Foreign or unauthorized scope accepted');
            } catch (\RuntimeException|AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
        config(['mcp.operator_emails' => [$this->actor->email]]);
        app(MarketIngestion::class)->ingest($this->actor, app(FixtureMarketDataProvider::class));
        try {
            $service->collect($this->actor, (string) Str::uuid(), [DB::table('pm_snapshots')->max('id')]);
            $this->fail('Synthetic snapshot accepted');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        Http::assertSentCount(1); // Discovery only; none of the refused scopes made a read.
        $this->assertDatabaseCount('pm_data_requests', 0);
    }

    public function test_public_book_math_keeps_opposite_depth_separate_and_refuses_float_prices(): void
    {
        $book = Fixture::book()['orderbook_fp'];
        $book['yes_dollars'][0][0] = 0.51;
        $this->expectException(\RuntimeException::class);
        app(KalshiResearchBook::class)->normalize($book, '0.01');
    }

    public function test_revocation_during_read_discards_observations(): void
    {
        $ids = $this->snapshots();
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake([
            'external-api.kalshi.com/trade-api/v2/markets/orderbooks?*' => Http::response(['orderbooks' => [Fixture::book(), Fixture::book('0.3')]]),
            'external-api.kalshi.com/trade-api/v2/series/KXCPI' => function () {
                config(['mcp.operator_emails' => []]);

                return Http::response(Fixture::series());
            },
        ]);
        $result = app(MarketDataObservation::class)->collect($this->actor, (string) Str::uuid(), $ids);
        $this->assertSame('rejected', $result['status']);
        $this->assertArrayNotHasKey('observations', $result);
        $this->assertStringNotContainsString('example.test', DB::table('pm_data_results')->sole()->payload);
    }

    public function test_invalid_series_scope_or_fee_metadata_is_not_a_successful_observation(): void
    {
        $ids = $this->snapshots();
        foreach ([['exchange_index', 1], ['ticker', 'SPORTS'], ['fee_multiplier', '-1'],
            ['fee_multiplier', '1e2'], ['contract_terms_url', ''], ['settlement_sources', null]] as [$field, $value]) {
            $series = Fixture::series();
            $series['series'][$field] = $value;
            $this->fakeReads(null, $series);
            $this->assertSame('rejected', app(MarketDataObservation::class)->collect($this->actor, (string) Str::uuid(), $ids)['status']);
        }
    }

    public function test_invalid_inputs_and_non_boolean_gate_fail_before_network_or_staging(): void
    {
        $ids = $this->snapshots();
        $this->fakeReads();
        foreach ([[], [$ids[0], $ids[0]], [(string) $ids[0]], [0], array_fill(0, 76, 1)] as $bad) {
            try {
                app(MarketDataObservation::class)->collect($this->actor, (string) Str::uuid(), $bad);
                $this->fail('Invalid scope accepted');
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        Http::assertNothingSent();
        $this->assertDatabaseCount('pm_data_requests', 0);
        config(['prediction_markets.market_observations_enabled' => 'false']);
        $this->expectException(\RuntimeException::class);
        app(MarketDataObservation::class)->collect($this->actor, (string) Str::uuid(), $ids);
    }
}
