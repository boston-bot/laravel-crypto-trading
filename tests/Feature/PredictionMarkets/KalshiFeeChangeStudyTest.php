<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\User;
use App\Services\PredictionMarkets\KalshiCostStudy;
use App\Services\PredictionMarkets\KalshiCpiMarketDataProvider;
use App\Services\PredictionMarkets\KalshiFeeChangeStudy;
use App\Services\PredictionMarkets\MarketDataObservation;
use App\Services\PredictionMarkets\MarketIngestion;
use App\Services\PredictionMarkets\PublicResearchHttp;
use Carbon\CarbonImmutable;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\KalshiMarketDataFixture as Fixture;
use Tests\TestCase;

class KalshiFeeChangeStudyTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private int $cost;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-06T18:00:10.123456Z');
        $this->actor = User::factory()->create();
        config(['mcp.operator_emails' => [$this->actor->email], 'prediction_markets.enabled' => true,
            'prediction_markets.market_observations_enabled' => true, 'prediction_markets.fee_changes_enabled' => true]);
        Http::fake([
            'external-api.kalshi.com/trade-api/v2/markets?*' => Http::response(['markets' => [Fixture::market()], 'cursor' => '']),
            'external-api.kalshi.com/trade-api/v2/markets/orderbooks?*' => Http::response(['orderbooks' => [Fixture::book()]]),
            'external-api.kalshi.com/trade-api/v2/series/KXCPI' => Http::response(Fixture::series()),
            'external-api.kalshi.com/trade-api/v2/markets/KXCPI-26NOV-T0.2' => Http::response(['market' => Fixture::market()]),
            'external-api.kalshi.com/trade-api/v2/events/KXCPI-26NOV?*' => Http::response(Fixture::event()),
        ]);
        app(MarketIngestion::class)->ingest($this->actor, app(KalshiCpiMarketDataProvider::class));
        $snapshot = DB::table('pm_snapshots')->value('id');
        app(MarketDataObservation::class)->collect($this->actor, (string) Str::uuid(), [$snapshot]);
        app(KalshiCostStudy::class)->study($this->actor, (string) Str::uuid(), $snapshot, DB::table('pm_data_results')->value('id'), Fixture::fills(), '0.0001');
        $this->cost = DB::table('pm_data_results')->max('id');
        CarbonImmutable::setTestNow('2026-12-07T05:00:00.123456Z');
        $this->fakeFeeds();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function fakeFeeds(array $seriesChanges = [], array $eventChanges = [], ?array $series = null, ?array $event = null, string $cursor = '', array $overrides = []): void
    {
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake(array_replace([
            'external-api.kalshi.com/trade-api/v2/series/KXCPI' => Http::response($series ?? Fixture::series()),
            'external-api.kalshi.com/trade-api/v2/events/KXCPI-26NOV?*' => Http::response($event ?? Fixture::event()),
            'external-api.kalshi.com/trade-api/v2/series/fee_changes?*' => Http::response(['series_fee_change_arr' => $seriesChanges]),
            'external-api.kalshi.com/trade-api/v2/events/fee_changes?*' => Http::response(['event_fee_changes' => $eventChanges, 'cursor' => $cursor]),
        ], $overrides));
    }

    private function study(?string $request = null, string $through = '2026-12-08T05:00:00Z', bool $dry = false): array
    {
        return app(KalshiFeeChangeStudy::class)->study($this->actor, $request ?? (string) Str::uuid(), $this->cost, $through, $dry);
    }

    public static function seriesChange(string $id = 'synthetic-change', string $at = '2026-12-07T06:00:00Z'): array
    {
        return ['id' => $id, 'series_ticker' => 'KXCPI', 'fee_type' => 'quadratic_with_maker_fees', 'fee_multiplier' => '1.00', 'scheduled_ts' => $at];
    }

    public static function eventChange(): array
    {
        return ['id' => 'synthetic-event-change', 'series_ticker' => 'KXCPI', 'event_ticker' => 'KXCPI-26NOV',
            'fee_type_override' => null, 'fee_multiplier_override' => null, 'scheduled_ts' => '2026-12-07T07:00:00Z'];
    }

    public function test_empty_feeds_are_immutable_evidence_and_never_guarantee_future_fees(): void
    {
        $request = (string) Str::uuid();
        $result = $this->study($request);
        $this->assertSame('completed', $result['status']);
        $this->assertTrue($result['current_metadata_matches_study']);
        $this->assertSame(0, $result['reported_changes_in_window']);
        $this->assertSame($result, $this->study(strtoupper($request)));
        Http::assertSentCount(4);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'show_historical=true') && str_contains($r->url(), 'series_ticker=KXCPI'));
        Http::assertSent(fn ($r) => str_contains($r->url(), '/events/fee_changes?event_ticker=KXCPI-26NOV&limit=100')
            && $r->method() === 'GET' && ! $r->hasHeader('Authorization') && ! $r->hasHeader('KALSHI-ACCESS-KEY'));
        $this->assertSame(DB::table('pm_data_results')->where('id', $this->cost)->value('fingerprint'), $result['cost_study_fingerprint']);
        $this->assertContains('FUTURE_FEE_STABILITY_UNPROVEN', $result['reasons']);
        $this->assertFalse($result['eligible_for_paper']);
        $this->assertFalse($result['execution_authorized']);
        $this->assertFalse($result['fee_applicability_verified']);
        $this->assertDatabaseCount('pm_data_results', 3);
        $this->assertDatabaseCount('pm_paper_orders', 0);
        $this->assertDatabaseCount('mcp_execution_intents', 0);
    }

    public function test_history_window_boundaries_and_override_clears_are_explicit(): void
    {
        $this->fakeFeeds([self::seriesChange('past', '2026-12-01T00:00:00Z'), self::seriesChange('later', '2026-12-09T00:00:00Z'),
            self::seriesChange('end', '2026-12-08T05:00:00Z'), self::seriesChange()], [self::eventChange()]);
        $result = $this->study();
        $this->assertSame('completed', $result['status']);
        $this->assertSame(3, $result['reported_changes_in_window']);
        $this->assertSame('2026-12-07T06:00:00.000000Z', $result['earliest_reported_change_in_window']);
        $this->assertSame('past', $result['reported_changes'][0]['id']);
        $this->assertTrue($result['reported_changes'][2]['clears_event_override']);
        $this->assertNull($result['reported_changes'][2]['fee']);
        $this->assertContains('REPORTED_FEE_CHANGE_IN_WINDOW', $result['reasons']);
    }

    public function test_exact_numeric_metadata_comparison_and_event_override_precedence(): void
    {
        $series = Fixture::series();
        $series['series']['fee_multiplier'] = '1.2500000';
        $this->fakeFeeds(series: $series);
        $this->assertTrue($this->study()['current_metadata_matches_study']);
        $event = Fixture::event();
        $event['event']['fee_type_override'] = 'flat';
        $event['event']['fee_multiplier_override'] = '0.01000000';
        $this->fakeFeeds(event: $event);
        $result = $this->study();
        $this->assertFalse($result['current_metadata_matches_study']);
        $this->assertSame('event_override', $result['current_fee_metadata']['fee_scope']);
        $this->assertSame('0.01000000', $result['current_fee_metadata']['multiplier']);
        $this->assertFalse($result['fee_applicability_verified']);
    }

    public function test_paginated_event_changes_preserve_exact_queries_and_every_page(): void
    {
        $this->fakeFeeds(overrides: ['external-api.kalshi.com/trade-api/v2/events/fee_changes?*' => Http::sequence()
            ->push(['event_fee_changes' => [self::eventChange()], 'cursor' => 'opaque&key=1'])
            ->push(['event_fee_changes' => [], 'cursor' => ''])]);
        $result = $this->study();
        $this->assertSame('completed', $result['status']);
        $this->assertCount(2, $result['provenance']['event_change_pages']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'cursor=opaque%26key%3D1'));
        Http::assertSentCount(5);
    }

    public function test_event_metadata_may_omit_both_optional_override_fields(): void
    {
        $event = Fixture::event();
        unset($event['event']['fee_type_override'], $event['event']['fee_multiplier_override']);
        $this->fakeFeeds(event: $event);
        $result = $this->study();
        $this->assertSame('completed', $result['status']);
        $this->assertSame('series', $result['current_fee_metadata']['fee_scope']);
        $this->assertTrue($result['current_metadata_matches_study']);
        $this->assertFalse($result['fee_applicability_verified']);
        Http::assertSentCount(4);
    }

    public function test_partial_event_metadata_and_omitted_change_pairs_are_rejected(): void
    {
        foreach (['fee_type_override', 'fee_multiplier_override'] as $field) {
            foreach ([null, '1'] as $remaining) {
                $event = Fixture::event();
                unset($event['event'][$field]);
                $other = $field === 'fee_type_override' ? 'fee_multiplier_override' : 'fee_type_override';
                $event['event'][$other] = $remaining;
                $this->fakeFeeds(event: $event);
                $this->assertSame('rejected', $this->study()['status']);
            }
        }
        $change = self::eventChange();
        unset($change['fee_type_override'], $change['fee_multiplier_override']);
        $this->fakeFeeds(eventChanges: [$change]);
        $this->assertSame('rejected', $this->study()['status']);
    }

    #[DataProvider('badRows')]
    public function test_malformed_cross_scope_or_unpaired_changes_reject_the_whole_study(array $row, bool $event): void
    {
        $this->fakeFeeds($event ? [] : [$row], $event ? [$row] : []);
        $result = $this->study();
        $this->assertSame('rejected', $result['status']);
        $this->assertArrayNotHasKey('provenance', $result);
        $this->assertArrayNotHasKey('current_fee_metadata', $result);
        $this->assertDatabaseCount('pm_data_results', 3);
    }

    public static function badRows(): array
    {
        return [[array_replace(self::seriesChange(), ['series_ticker' => 'KXCPIYOY']), false],
            [array_replace(self::seriesChange(), ['fee_multiplier' => 'NaN']), false],
            [array_replace(self::seriesChange(), ['scheduled_ts' => '2026-02-30T00:00:00Z']), false],
            [array_replace(self::seriesChange(), ['scheduled_ts' => '2026-12-07 00:00:00']), false],
            [array_replace(self::seriesChange(), ['fee_type' => 'unknown']), false],
            [array_replace(self::eventChange(), ['event_ticker' => 'KXCPI-26DEC']), true],
            [array_replace(self::eventChange(), ['fee_multiplier_override' => '1']), true]];
    }

    public function test_cursor_cycles_duplicates_and_bounds_never_publish_partial_evidence(): void
    {
        $this->fakeFeeds(cursor: 'repeated');
        $this->assertSame('rejected', $this->study()['status']);
        Http::assertSentCount(5);
        $this->fakeFeeds([self::seriesChange(), self::seriesChange()]);
        $this->assertSame('rejected', $this->study()['status']);
        $this->fakeFeeds(array_fill(0, 501, self::seriesChange()));
        $this->assertSame('rejected', $this->study()['status']);
    }

    public function test_page_exhaustion_and_nonterminal_series_cursor_are_not_complete_reads(): void
    {
        $sequence = Http::sequence();
        for ($i = 0; $i < 5; $i++) {
            $sequence->push(['event_fee_changes' => [], 'cursor' => 'next-'.$i]);
        }
        $this->fakeFeeds(overrides: ['external-api.kalshi.com/trade-api/v2/events/fee_changes?*' => $sequence]);
        $this->assertSame('rejected', $this->study()['status']);
        Http::assertSentCount(8);
        $this->fakeFeeds(overrides: ['external-api.kalshi.com/trade-api/v2/series/fee_changes?*' => Http::response(['series_fee_change_arr' => [], 'cursor' => 'more'])]);
        $this->assertSame('rejected', $this->study()['status']);
        Http::assertSentCount(3);
    }

    #[DataProvider('failedStatuses')]
    public function test_last_page_failure_is_sanitized_and_never_retried(int $status): void
    {
        $this->fakeFeeds(overrides: ['external-api.kalshi.com/trade-api/v2/events/fee_changes?*' => Http::response('SECRET hostile failure', $status)]);
        $request = (string) Str::uuid();
        $result = $this->study($request);
        $this->assertSame('rejected', $result['status']);
        $this->assertSame($result, $this->study($request));
        Http::assertSentCount(4);
        $this->assertStringNotContainsString('SECRET', DB::table('pm_data_results')->orderByDesc('id')->value('payload'));
    }

    public static function failedStatuses(): array
    {
        return [[429], [302], [500]];
    }

    public function test_disabled_dry_run_revocation_and_offline_review(): void
    {
        config(['prediction_markets.fee_changes_enabled' => false]);
        $this->assertSame(['status' => 'disabled'], $this->study());
        Http::assertNothingSent();
        config(['prediction_markets.fee_changes_enabled' => true]);
        $this->artisan('prediction:fee-changes', ['--actor' => $this->actor->id, '--request' => (string) Str::uuid(),
            '--cost-study' => $this->cost, '--through' => '2026-12-08T05:00:00Z', '--dry-run' => true])
            ->expectsOutputToContain('dry_run')->assertSuccessful();
        $this->assertDatabaseCount('pm_data_results', 2);
        $request = (string) Str::uuid();
        $result = $this->study($request);
        config(['prediction_markets.fee_changes_enabled' => false]);
        $this->fakeFeeds();
        $this->assertSame($result, app(KalshiFeeChangeStudy::class)->show($this->actor, $request));
        $this->artisan('prediction:fee-changes', ['--actor' => $this->actor->id, '--request' => $request, '--show' => true])->assertSuccessful();
        Http::assertNothingSent();
        config(['prediction_markets.fee_changes_enabled' => true]);
        $this->fakeFeeds(overrides: ['external-api.kalshi.com/trade-api/v2/events/fee_changes?*' => function () {
            config(['prediction_markets.fee_changes_enabled' => false]);

            return Http::response(['event_fee_changes' => [], 'cursor' => '']);
        }]);
        $this->assertSame('rejected', $this->study()['status']);
    }

    public function test_changes_effective_during_sequential_reads_are_not_treated_as_stable(): void
    {
        $this->fakeFeeds([self::seriesChange('during', '2026-12-07T05:00:01Z')], overrides: ['external-api.kalshi.com/trade-api/v2/events/fee_changes?*' => function () {
            CarbonImmutable::setTestNow('2026-12-07T05:00:02Z');

            return Http::response(['event_fee_changes' => [], 'cursor' => '']);
        }]);
        $result = $this->study();
        $this->assertSame('completed', $result['status']);
        $this->assertContains('FEE_CHANGE_DURING_READ_WINDOW', $result['reasons']);
        $this->assertFalse($result['fee_applicability_verified']);
    }

    public function test_invalid_horizon_wrong_owner_and_wrong_study_type_do_not_read_network(): void
    {
        foreach (['2026-12-01T00:00:00Z', '2027-02-01T00:00:00Z', '2026-12-07 10:00:00', '2026-02-30T00:00:00Z'] as $through) {
            try {
                $this->study(through: $through);
                $this->fail('Invalid horizon accepted.');
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        try {
            app(KalshiFeeChangeStudy::class)->study($this->actor, (string) Str::uuid(), $this->cost - 1, '2026-12-08T05:00:00Z');
            $this->fail('Wrong result type accepted.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        Http::assertNothingSent();
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$other->email]]);
        $this->expectException(\RuntimeException::class);
        app(KalshiFeeChangeStudy::class)->study($other, (string) Str::uuid(), $this->cost, '2026-12-08T05:00:00Z');
    }

    public function test_changed_request_and_interrupted_claims_never_replay_reads(): void
    {
        $request = (string) Str::uuid();
        $this->study($request);
        $row = DB::table('pm_data_requests')->orderByDesc('id')->first();
        $pending = (string) Str::uuid();
        DB::table('pm_data_requests')->insert(['user_id' => $this->actor->id, 'request_id' => $pending,
            'fingerprint' => $row->fingerprint, 'inputs' => $row->inputs, 'created_at' => $row->created_at]);
        $this->assertSame('pending_or_interrupted', $this->study($pending)['status']);
        Http::assertSentCount(4);
        $this->expectException(\RuntimeException::class);
        $this->study($request, '2026-12-09T05:00:00Z');
    }

    public function test_fixed_fee_routes_reject_extra_parameters_and_preserve_numeric_lexemes(): void
    {
        foreach ([['kalshi_cpi_series_fee_changes', ['series_ticker' => 'OTHER']],
            ['kalshi_cpi_event_fee_changes', ['event_ticker' => 'OTHER']],
            ['kalshi_cpi_event_fee_changes', ['event_ticker' => 'KXCPI-26NOV', 'url' => 'http://127.0.0.1']],
            ['kalshi_cpi_event_fee_changes', ['event_ticker' => 'KXCPI-26NOV', 'cursor' => "bad\nheader"]]] as [$resource, $query]) {
            try {
                app(PublicResearchHttp::class)->get($resource, $query);
                $this->fail('Invalid fee source accepted.');
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        Http::assertNothingSent();
        $this->fakeFeeds(overrides: ['external-api.kalshi.com/trade-api/v2/series/fee_changes?*' => Http::response('{"series_fee_change_arr":[{"fee_multiplier":0.100000000000000005}]}', 200)]);
        $read = app(PublicResearchHttp::class)->get('kalshi_cpi_series_fee_changes');
        $this->assertSame('0.100000000000000005', $read['payload']['series_fee_change_arr'][0]['fee_multiplier']);
    }

    public function test_offline_review_refuses_other_owners_and_other_research_result_types(): void
    {
        $request = (string) Str::uuid();
        $this->study($request);
        $costRequest = DB::table('pm_data_requests as q')->join('pm_data_results as r', 'r.request_id', '=', 'q.id')
            ->where('r.id', $this->cost)->value('q.request_id');
        try {
            app(KalshiFeeChangeStudy::class)->show($this->actor, $costRequest);
            $this->fail('Another research type accepted.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$other->email]]);
        $this->fakeFeeds();
        $this->expectException(RecordsNotFoundException::class);
        app(KalshiFeeChangeStudy::class)->show($other, $request);
    }

    public function test_local_clock_regression_rejects_collection_and_expired_horizon_is_explicit(): void
    {
        $this->fakeFeeds(overrides: ['external-api.kalshi.com/trade-api/v2/events/fee_changes?*' => function () {
            CarbonImmutable::setTestNow('2026-12-07T04:59:59Z');

            return Http::response(['event_fee_changes' => [], 'cursor' => '']);
        }]);
        $this->assertSame('rejected', $this->study()['status']);
        CarbonImmutable::setTestNow('2026-12-07T05:00:00Z');
        $this->fakeFeeds(overrides: ['external-api.kalshi.com/trade-api/v2/events/fee_changes?*' => function () {
            CarbonImmutable::setTestNow('2026-12-07T05:00:02Z');

            return Http::response(['event_fee_changes' => [], 'cursor' => '']);
        }]);
        $result = $this->study(through: '2026-12-07T05:00:01Z');
        $this->assertSame('completed', $result['status']);
        $this->assertContains('REQUESTED_HORIZON_ENDED_DURING_READ', $result['reasons']);
        $this->assertFalse($result['fee_applicability_verified']);
    }
}
