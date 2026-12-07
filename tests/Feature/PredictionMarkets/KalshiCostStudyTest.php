<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\User;
use App\Services\PredictionMarkets\KalshiCostStudy;
use App\Services\PredictionMarkets\KalshiCpiMarketDataProvider;
use App\Services\PredictionMarkets\MarketDataObservation;
use App\Services\PredictionMarkets\MarketIngestion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\KalshiMarketDataFixture as Fixture;
use Tests\TestCase;

class KalshiCostStudyTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private int $snapshot;

    private int $observation;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-06T18:00:10.123456Z');
        $this->actor = User::factory()->create();
        config(['mcp.operator_emails' => [$this->actor->email], 'prediction_markets.enabled' => true,
            'prediction_markets.market_observations_enabled' => true]);
        Http::fake([
            'external-api.kalshi.com/trade-api/v2/markets?*' => Http::response(['markets' => [Fixture::market()], 'cursor' => '']),
            'external-api.kalshi.com/trade-api/v2/markets/orderbooks?*' => Http::response(['orderbooks' => [Fixture::book()]]),
            'external-api.kalshi.com/trade-api/v2/series/KXCPI' => Http::response(Fixture::series()),
        ]);
        app(MarketIngestion::class)->ingest($this->actor, app(KalshiCpiMarketDataProvider::class));
        $this->snapshot = DB::table('pm_snapshots')->value('id');
        app(MarketDataObservation::class)->collect($this->actor, (string) Str::uuid(), [$this->snapshot]);
        $this->observation = DB::table('pm_data_results')->value('id');
        $this->fakeEvidence();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function fakeEvidence(?array $market = null, ?array $event = null, ?array $series = null): void
    {
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake([
            'external-api.kalshi.com/trade-api/v2/markets/KXCPI-26NOV-T0.2' => Http::response(['market' => $market ?? Fixture::market()]),
            'external-api.kalshi.com/trade-api/v2/events/KXCPI-26NOV?*' => Http::response($event ?? Fixture::event()),
            'external-api.kalshi.com/trade-api/v2/series/KXCPI' => Http::response($series ?? Fixture::series()),
        ]);
    }

    private function study(?string $request = null, bool $dryRun = false): array
    {
        return app(KalshiCostStudy::class)->study($this->actor, $request ?? (string) Str::uuid(), $this->snapshot,
            $this->observation, Fixture::fills(), '0.0001', $dryRun);
    }

    public function test_contract_bound_conditional_costs_are_immutable_idempotent_and_never_eligible(): void
    {
        $request = (string) Str::uuid();
        $result = $this->study($request);
        $this->assertSame('completed', $result['status']);
        $this->assertTrue($result['rule_content_matches_snapshot']);
        $this->assertSame('0.021900', $result['calculation']['total_net_fee']);
        $this->assertSame('-0.521900', $result['calculation']['total_balance_change']);
        $this->assertSame('series', $result['calculation']['schedule']['fee_scope']);
        $this->assertFalse($result['fee_applicability_verified']);
        $this->assertFalse($result['eligible_for_paper']);
        $this->assertFalse($result['execution_authorized']);
        $this->assertSame($result, $this->study(strtoupper($request)));
        Http::assertSentCount(3);
        Http::assertSent(fn ($r) => $r->method() === 'GET' && str_contains($r->url(), '/events/KXCPI-26NOV?exclude_markets=true')
            && ! $r->hasHeader('Authorization') && ! $r->hasHeader('KALSHI-ACCESS-KEY'));
        $this->assertDatabaseCount('pm_data_requests', 2);
        $this->assertDatabaseCount('pm_data_results', 2);
        $this->assertDatabaseCount('pm_forecasts', 0);
        $this->assertDatabaseCount('pm_paper_orders', 0);
        $this->assertDatabaseCount('mcp_execution_intents', 0);
    }

    public function test_event_override_wins_and_cpi_maker_fees_are_not_assumed_zero(): void
    {
        $event = Fixture::event();
        $event['event']['fee_type_override'] = 'quadratic_with_maker_fees';
        $event['event']['fee_multiplier_override'] = '0.5';
        $this->fakeEvidence(event: $event);
        $fills = Fixture::fills();
        $fills[0]['liquidity'] = 'maker';
        $result = app(KalshiCostStudy::class)->study($this->actor, (string) Str::uuid(), $this->snapshot,
            $this->observation, $fills, '0.0001');
        $this->assertSame('event_override', $result['calculation']['schedule']['fee_scope']);
        $this->assertSame('0.01750000', $result['calculation']['schedule']['maker_coefficient']);
        $this->assertSame('0.002200', $result['calculation']['total_net_fee']);
    }

    #[DataProvider('changedTerms')]
    public function test_changed_contract_terms_preserve_evidence_but_suppress_cost_calculation(string $field, mixed $value): void
    {
        $market = Fixture::market();
        $market[$field] = $value;
        $this->fakeEvidence($market);
        $result = $this->study();
        $this->assertSame('completed', $result['status']);
        $this->assertFalse($result['rule_content_matches_snapshot']);
        $this->assertNull($result['calculation']);
        $this->assertContains('CONTRACT_CHANGED_SINCE_DISCOVERY', $result['reasons']);
        $this->assertSame($value, $result['provenance']['market']['payload']['market'][$field]);
    }

    public static function changedTerms(): array
    {
        return [['rules_primary', 'SYNTHETIC changed rule'], ['floor_strike', '0.3'], ['close_time', '2026-12-09T13:29:00Z'],
            ['notional_value_dollars', '2.0000'], ['price_level_structure', 'subpenny'], ['settlement_bounds_type', 'new_unreviewed_type']];
    }

    public function test_flat_unknown_and_closed_markets_do_not_become_zero_fee_calculations(): void
    {
        foreach (['flat', 'future_unknown_type'] as $type) {
            $series = Fixture::series();
            $series['series']['fee_type'] = $type;
            $this->fakeEvidence(series: $series);
            $result = $this->study();
            $this->assertSame('completed', $result['status']);
            $this->assertNull($result['calculation']);
            $this->assertContains('UNSUPPORTED_FEE_MODEL', $result['reasons']);
        }
        $market = Fixture::market();
        $market['status'] = 'closed';
        $this->fakeEvidence($market);
        $result = $this->study();
        $this->assertNull($result['calculation']);
        $this->assertContains('MARKET_CLOSED_OR_UNAVAILABLE', $result['reasons']);
    }

    public function test_malformed_scope_overrides_and_future_metadata_fail_closed(): void
    {
        foreach ([['market', 'event_ticker', 'KXCPI-26DEC'], ['market', 'exchange_index', 1],
            ['market', 'updated_time', '2026-02-30T00:00:00Z'], ['market', 'updated_time', '2027-01-01T00:00:00Z'],
            ['event', 'fee_type_override', 'quadratic'], ['event', 'exchange_index', 1], ['series', 'fee_multiplier', 'NaN']] as [$kind, $field, $value]) {
            $market = Fixture::market();
            $event = Fixture::event();
            $series = Fixture::series();
            if ($kind === 'market') {
                $market[$field] = $value;
            } elseif ($kind === 'event') {
                $event['event'][$field] = $value;
            } else {
                $series['series'][$field] = $value;
            }
            $this->fakeEvidence($market, $event, $series);
            $this->assertSame('rejected', $this->study()['status']);
        }
    }

    public function test_disabled_dry_run_and_cli_are_scoped_and_explicit(): void
    {
        config(['prediction_markets.market_observations_enabled' => false]);
        $this->assertSame(['status' => 'disabled'], $this->study());
        Http::assertNothingSent();
        config(['prediction_markets.market_observations_enabled' => true]);
        $this->artisan('prediction:cost-study', ['--actor' => $this->actor->id, '--snapshot' => $this->snapshot,
            '--observation' => $this->observation, '--request' => (string) Str::uuid(), '--precision' => '0.0001',
            '--fill' => ['buy,taker,0.50,1.00'], '--dry-run' => true])->expectsOutputToContain('0.021900')->assertSuccessful();
        $this->assertDatabaseCount('pm_data_requests', 1);
        $this->assertDatabaseCount('pm_data_results', 1);
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$other->email]]);
        $this->expectException(\RuntimeException::class);
        app(KalshiCostStudy::class)->study($other, (string) Str::uuid(), $this->snapshot, $this->observation, Fixture::fills(), '0.0001');
    }

    public function test_invalid_fill_scope_and_changed_request_inputs_never_trigger_extra_http(): void
    {
        $service = app(KalshiCostStudy::class);
        foreach ([[], array_replace(Fixture::fills(), [0 => array_replace(Fixture::fills()[0], ['price' => 0.5])])] as $fills) {
            try {
                $service->study($this->actor, (string) Str::uuid(), $this->snapshot, $this->observation, $fills, '0.0001');
                $this->fail('Invalid fill accepted');
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        Http::assertNothingSent();
        $request = (string) Str::uuid();
        $this->study($request);
        try {
            $service->study($this->actor, $request, $this->snapshot, $this->observation, Fixture::fills(), '0.01');
            $this->fail('Changed assumptions reused request');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        Http::assertSentCount(3);
    }

    #[DataProvider('failedReadStatuses')]
    public function test_upstream_failure_retains_only_sanitized_rejection_and_does_not_retry(int $status): void
    {
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake(['external-api.kalshi.com/trade-api/v2/markets/KXCPI-26NOV-T0.2' => Http::response('SECRET hostile source', $status)]);
        $request = (string) Str::uuid();
        $result = $this->study($request);
        $this->assertSame('rejected', $result['status']);
        $this->assertSame($result, $this->study($request));
        $this->assertStringNotContainsString('SECRET', DB::table('pm_data_results')->orderByDesc('id')->value('payload'));
        Http::assertSentCount(1);
    }

    public static function failedReadStatuses(): array
    {
        return [[401], [403], [429], [500], [302]];
    }

    public function test_interrupted_cost_study_and_reused_observation_request_do_not_read_again(): void
    {
        $request = (string) Str::uuid();
        $this->study($request);
        $prior = DB::table('pm_data_requests')->orderByDesc('id')->first();
        $interrupted = (string) Str::uuid();
        DB::table('pm_data_requests')->insert(['user_id' => $this->actor->id, 'request_id' => $interrupted,
            'fingerprint' => $prior->fingerprint, 'inputs' => $prior->inputs, 'created_at' => $prior->created_at]);
        $this->assertSame('pending_or_interrupted', $this->study($interrupted)['status']);
        Http::assertSentCount(3);
        $observationRequest = DB::table('pm_data_requests')->orderBy('id')->value('request_id');
        $this->expectException(\RuntimeException::class);
        $this->study($observationRequest);
    }

    public function test_revocation_during_cost_read_discards_the_provider_payload(): void
    {
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/series/KXCPI')) {
                config(['prediction_markets.market_observations_enabled' => false]);

                return Http::response(Fixture::series());
            }
            if (str_contains($request->url(), '/events/')) {
                return Http::response(Fixture::event());
            }

            return Http::response(['market' => Fixture::market()]);
        });
        $result = $this->study();
        $this->assertSame('rejected', $result['status']);
        $this->assertArrayNotHasKey('calculation', $result);
        $this->assertArrayNotHasKey('provenance', $result);
    }

    public function test_changed_document_reference_prevents_calculation_and_is_never_fetched(): void
    {
        $series = Fixture::series();
        $series['series']['contract_terms_url'] = 'http://127.0.0.1/private';
        $this->fakeEvidence(series: $series);
        $result = $this->study();
        $this->assertSame('completed', $result['status']);
        $this->assertFalse($result['contract_document_references_match']);
        $this->assertNull($result['calculation']);
        $this->assertContains('CONTRACT_DOCUMENT_REFERENCE_CHANGED', $result['reasons']);
        Http::assertSentCount(3);
    }
}
