<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\User;
use App\Services\PredictionMarkets\BinaryEconomics;
use App\Services\PredictionMarkets\CpiBaseline;
use App\Services\PredictionMarkets\CpiEvidence;
use App\Services\PredictionMarkets\FixtureMarketDataProvider;
use App\Services\PredictionMarkets\KalshiCpiMarketDataProvider;
use App\Services\PredictionMarkets\MarketIngestion;
use App\Services\PredictionMarkets\MarketSnapshot;
use App\Services\PredictionMarkets\PublicResearchHttp;
use App\Services\PredictionMarkets\ResearchEvaluation;
use App\Services\PredictionMarkets\ResearchEvidence;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ResearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-06T18:00:10Z');
        config(['prediction_markets.enabled' => true, 'mcp.operator_emails' => ['operator@example.test']]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operator(): User
    {
        return User::factory()->create(['email' => 'operator@example.test']);
    }

    private function cpi(): array
    {
        return json_decode(file_get_contents(resource_path('fixtures/prediction-markets/cpi-evidence.json')), true);
    }

    /** Synthetic response constructed from the reviewed schema, never a live capture. */
    private function market(): array
    {
        return ['ticker' => 'KXCPI-26NOV-T0.2', 'event_ticker' => 'KXCPI-26NOV', 'market_type' => 'binary',
            'title' => 'SYNTHETIC schema test', 'strike_type' => 'greater', 'floor_strike' => '0.2',
            'rules_primary' => 'SYNTHETIC rules: monthly CPI increase > 0.2%', 'rules_secondary' => 'Not a verified contract.',
            'price_level_structure' => 'linear_cent', 'price_ranges' => [['end' => '1.0000', 'start' => '0.0000', 'step' => '0.0100']],
            'status' => 'active', 'notional_value_dollars' => '1.0000', 'updated_time' => '2026-12-05T18:00:00.123456Z',
            'close_time' => '2026-12-10T13:29:00Z', 'yes_bid_dollars' => '0.53', 'yes_ask_dollars' => '0.55',
            'no_bid_dollars' => '0.43', 'no_ask_dollars' => '0.47'];
    }

    public function test_kalshi_exact_normalization_pagination_and_unknown_quote_time(): void
    {
        Http::fake([
            'external-api.kalshi.com/*' => Http::sequence()
                ->push(['markets' => [$this->market()], 'cursor' => 'page2'])
                ->push(['markets' => [], 'cursor' => '']),
        ]);
        $actor = $this->operator();
        $result = app(MarketIngestion::class)->ingest($actor, app(KalshiCpiMarketDataProvider::class));
        $this->assertFalse($result['synthetic']);
        $this->assertSame(1, $result['markets']);
        $snapshot = DB::table('pm_snapshots')->sole();
        $data = json_decode($snapshot->payload, true);
        $this->assertSame('0.2', $data['rules']['threshold']);
        $this->assertSame('2026-11', $data['rules']['period']);
        $this->assertNull($data['quote_source_at']);
        $this->assertStringContainsString('EXTERNAL_VENUE', implode(',', MarketSnapshot::from($data, CarbonImmutable::now())->reasons(CarbonImmutable::now(), 'kalshi_public_cpi_v1')));
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->method() === 'GET' && $request['series_ticker'] === 'KXCPI' && ($request['cursor'] ?? null) === 'page2' && ! $request->hasHeader('Authorization'));
        $this->actingAs($actor)->get('/mcp/prediction-markets')->assertOk()->assertSee('QUOTE_SOURCE_TIME_UNKNOWN')->assertSee('EXTERNAL VENUE');
    }

    #[DataProvider('badProviders')]
    public function test_provider_failure_never_publishes_partial_revision(int $status): void
    {
        Http::fake(['external-api.kalshi.com/*' => Http::sequence()->push(['markets' => [$this->market()], 'cursor' => 'page2'])->push('private upstream detail', $status, ['Retry-After' => '120'])]);
        try {
            app(MarketIngestion::class)->ingest($this->operator(), app(KalshiCpiMarketDataProvider::class));
            $this->fail('Failed page accepted');
        } catch (RuntimeException $e) {
            $this->assertNull($e->getPrevious());
        }
        $this->assertDatabaseCount('pm_snapshots', 0);
        $this->assertDatabaseCount('pm_runs', 1);
        Http::assertSentCount(2);
        $this->assertStringNotContainsString('private upstream', json_encode(DB::table('pm_runs')->get()));
    }

    public static function badProviders(): array
    {
        return [[401], [403], [429], [500], [302]];
    }

    public function test_provider_timeout_malformed_json_and_unapproved_resources_are_sanitized(): void
    {
        Http::fake(['external-api.kalshi.com/*' => Http::failedConnection('secret'), 'api.bls.gov/*' => Http::response('{malformed')]);
        foreach (['kalshi_cpi', 'bls_cpi', 'https://localhost/credential'] as $resource) {
            try {
                app(PublicResearchHttp::class)->get($resource);
                $this->fail('Bad provider input accepted');
            } catch (RuntimeException $e) {
                $this->assertNull($e->getPrevious());
                $this->assertStringNotContainsString('secret', $e->getMessage());
            }
        }
        Http::assertSentCount(2);
    }

    #[DataProvider('malformedMarkets')]
    public function test_unreviewed_provider_structures_are_refused(string $field, mixed $value): void
    {
        $market = $this->market();
        data_set($market, $field, $value);
        Http::fake(['external-api.kalshi.com/*' => Http::response(['markets' => [$market], 'cursor' => ''])]);
        $this->expectException(\Throwable::class);
        $page = app(KalshiCpiMarketDataProvider::class)->discoverMarkets();
        MarketSnapshot::from($page->markets[0], CarbonImmutable::now());
    }

    public static function malformedMarkets(): array
    {
        return [['market_type', 'scalar'], ['event_ticker', 'SPORTS-26NOV'], ['strike_type', 'between'],
            ['floor_strike', 'NaN'], ['yes_ask_dollars', '0.9999'], ['notional_value_dollars', '2'],
            ['price_ranges.0.step', '0.0010'], ['updated_time', '2026-12-06T18:00:11Z'],
            ['updated_time', '2026-02-30T18:00:00Z'], ['close_time', 'not-a-date']];
    }

    public function test_bls_current_vintage_preserves_missing_values_and_does_not_backdate_availability(): void
    {
        $body = $this->cpi();
        $body['Results']['series'][0]['data'][4]['value'] = '-';
        $body['Results']['series'][0]['data'][5]['footnotes'] = [['code' => 'P', 'text' => 'Preliminary']];
        Http::fake(['api.bls.gov/*' => Http::response($body)]);
        app(ResearchEvidence::class)->collect($this->operator(), false);
        $row = DB::table('pm_evidence')->sole();
        $data = json_decode($row->payload, true);
        $this->assertNull($row->published_at);
        $this->assertSame('current_at_retrieval', $data['vintage']);
        $this->assertSame(['2024-05', '2024-06'], $data['missing_periods']);
        $this->assertSame('-', $data['source_payload']['Results']['series'][0]['data'][4]['value']);
        $this->assertArrayNotHasKey('2024-05', $data['values']);
        $this->assertSame('2026-12-06T18:00:10.000000Z', $data['available_at']);
        Http::assertSent(fn ($request) => $request->method() === 'GET' && str_ends_with($request->url(), '/CUSR0000SA0'));
    }

    public function test_bls_duplicate_future_unknown_series_and_partial_message_fail_closed(): void
    {
        $body = $this->cpi();
        $variants = [$body, $body, $body, $body];
        $variants[0]['Results']['series'][0]['data'][] = $body['Results']['series'][0]['data'][0];
        $variants[1]['Results']['series'][0]['data'][0]['year'] = '2027';
        $variants[2]['Results']['series'][0]['seriesID'] = 'OTHER';
        $variants[3]['message'] = ['Partial response'];
        foreach ($variants as $bad) {
            try {
                app(CpiEvidence::class)->normalize($bad, CarbonImmutable::now(), true);
                $this->fail('Invalid evidence accepted');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_baseline_is_repeatable_point_in_time_rounded_strict_threshold_with_conservative_uncertainty(): void
    {
        $rules = app(FixtureMarketDataProvider::class)->discoverMarkets()->markets[0]['rules'];
        $data = app(CpiEvidence::class)->normalize($this->cpi(), CarbonImmutable::now(), true);
        $model = app(CpiBaseline::class);
        $forecast = $model->forecast($rules, $data, CarbonImmutable::now());
        $this->assertSame($forecast, $model->forecast($rules, $data, CarbonImmutable::now()));
        $this->assertSame('descriptive_baseline', $forecast['status']);
        $this->assertSame(24, $forecast['sample_size']);
        $this->assertSame('0', $forecast['interval_low']);
        $this->assertSame('1', $forecast['interval_high']);
        $this->assertNull($forecast['effective_sample_size']);
        $this->assertSame('2026-10', $forecast['training_cutoff']);
        // All synthetic changes round to 0.3. Equality is not greater-than.
        $rules['threshold'] = '0.3';
        $this->assertSame('0.038461538461538462', $model->forecast($rules, $data, CarbonImmutable::now())['p_yes']);
        $this->assertSame('abstain', $model->forecast($rules, $data, CarbonImmutable::now()->subSecond())['status']);
        $data['values']['2026-11'] = '334';
        $this->assertContains('EVIDENCE_STALE_OR_TARGET_LEAKAGE', $model->forecast($rules, $data, CarbonImmutable::now())['reasons']);
    }

    public function test_synthetic_research_workflow_is_idempotent_scoped_and_never_an_order_or_known_ev(): void
    {
        $actor = $this->operator();
        app(MarketIngestion::class)->ingest($actor, app(FixtureMarketDataProvider::class));
        app(ResearchEvidence::class)->collect($actor, true);
        $id = DB::table('pm_snapshots')->value('id');
        $service = app(ResearchEvaluation::class);
        $first = $service->evaluate($actor, $id, CarbonImmutable::now());
        $this->assertSame($first, $service->evaluate($actor, $id, CarbonImmutable::now()));
        $this->assertSame($first, $service->evaluate($actor, $id, CarbonImmutable::now()->setTimezone('America/Chicago')));
        $this->assertDatabaseCount('pm_forecasts', 1);
        $this->assertDatabaseCount('pm_evaluations', 2);
        $this->assertDatabaseCount('mcp_execution_intents', 0);
        $this->assertDatabaseCount('mcp_paper_sim_orders', 0);
        foreach ($first['evaluations'] as $evaluation) {
            $this->assertFalse($evaluation['eligible_for_paper']);
            $this->assertNull($evaluation['expected_value']);
            $this->assertSame('research_only', $evaluation['decision']);
        }
        $this->actingAs($actor)->get('/mcp/prediction-markets')->assertOk()->assertSee('Descriptive CPI baseline')->assertSee('current at retrieval')->assertSee('FEES_AND_EXECUTION_SEMANTICS_UNVERIFIED');
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$actor->email, $other->email]]);
        $this->actingAs($other)->get('/mcp/prediction-markets')->assertOk()->assertDontSee($first['fingerprint']);
        $this->expectException(RuntimeException::class);
        $service->evaluate($other, $id, CarbonImmutable::now());
    }

    public function test_missing_future_evidence_closed_market_and_dry_runs_do_not_guess_or_enqueue(): void
    {
        $actor = $this->operator();
        app(MarketIngestion::class)->ingest($actor, app(FixtureMarketDataProvider::class));
        $id = DB::table('pm_snapshots')->value('id');
        $result = app(ResearchEvaluation::class)->evaluate($actor, $id, CarbonImmutable::now(), true);
        $this->assertSame('abstain', $result['forecast']['status']);
        app(ResearchEvidence::class)->collect($actor, true, true);
        $this->assertDatabaseCount('pm_evidence', 0);
        $this->assertDatabaseCount('pm_forecasts', 0);
        app(ResearchEvidence::class)->collect($actor, true);
        $this->expectException(RuntimeException::class);
        app(ResearchEvaluation::class)->evaluate($actor, $id, CarbonImmutable::parse('2026-12-11T18:00:00Z'), true);
    }

    public function test_disabled_evidence_does_not_access_network_or_persist_and_cli_requires_explicit_source(): void
    {
        $actor = $this->operator();
        config(['prediction_markets.enabled' => false]);
        $this->assertSame('disabled', app(ResearchEvidence::class)->collect($actor, false)['status']);
        $this->assertSame('disabled', app(ResearchEvaluation::class)->evaluate($actor, 123, CarbonImmutable::now())['status']);
        $this->artisan('prediction:evidence', ['--actor' => $actor->id])->assertFailed();
        $this->artisan('prediction:discover', ['--actor' => $actor->id, '--fixture' => true, '--kalshi' => true])->assertFailed();
        $this->assertDatabaseCount('pm_evidence', 0);
        Http::assertNothingSent();
    }

    public function test_microsecond_cutoff_excludes_later_retrieval_and_closed_markets_abstain(): void
    {
        $actor = $this->operator();
        CarbonImmutable::setTestNow('2026-12-06T18:00:09.123456Z');
        app(MarketIngestion::class)->ingest($actor, app(FixtureMarketDataProvider::class));
        $id = DB::table('pm_snapshots')->value('id');
        CarbonImmutable::setTestNow('2026-12-06T18:00:10.123456Z');
        app(ResearchEvidence::class)->collect($actor, true);
        $service = app(ResearchEvaluation::class);
        $cutoff = CarbonImmutable::parse('2026-12-06T18:00:10.123455Z');
        $this->assertContains('EVIDENCE_UNAVAILABLE_AS_OF', $service->evaluate($actor, $id, $cutoff, true)['forecast']['reasons']);
        $result = $service->evaluate($actor, $id, CarbonImmutable::now(), true);
        $this->assertSame('descriptive_baseline', $result['forecast']['status']);
        $this->assertDatabaseCount('pm_forecasts', 0);
        CarbonImmutable::setTestNow('2026-12-11T18:00:00Z');
        $this->assertContains('MARKET_CLOSED_OR_UNAVAILABLE', $service->evaluate($actor, $id, CarbonImmutable::now(), true)['forecast']['reasons']);
    }

    public function test_real_and_synthetic_evidence_never_mix_and_cli_cutoffs_are_strict(): void
    {
        $actor = $this->operator();
        app(MarketIngestion::class)->ingest($actor, app(FixtureMarketDataProvider::class));
        Http::fake(['api.bls.gov/*' => Http::response($this->cpi())]);
        app(ResearchEvidence::class)->collect($actor, false);
        $id = DB::table('pm_snapshots')->value('id');
        $result = app(ResearchEvaluation::class)->evaluate($actor, $id, CarbonImmutable::now(), true);
        $this->assertContains('EVIDENCE_UNAVAILABLE_AS_OF', $result['forecast']['reasons']);
        $this->artisan('prediction:evaluate', ['--actor' => $actor->id, '--snapshot' => $id, '--as-of' => '2026-02-30T00:00:00Z'])->assertFailed();
        $this->artisan('prediction:evaluate', ['--actor' => $actor->id, '--snapshot' => $id, '--as-of' => '2026-12-06T18:00:10Z', '--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount('pm_forecasts', 0);
    }

    public function test_binary_math_exact_yes_no_and_outcome_dependent_charges(): void
    {
        $math = app(BinaryEconomics::class);
        $yes = $math->evaluate('yes', '0.75', '0.55', '0.02');
        $this->assertSame('0.18', $yes['expected_net_profit']);
        $this->assertSame('0.315789473684210526', $yes['expected_return_on_cost']);
        $this->assertSame('0.570000000000000000', $yes['break_even_probability']);
        $this->assertSame('0.43', $yes['profit_if_win']);
        $this->assertSame('0.57', $yes['max_loss']);
        $this->assertSame('0.25', $math->evaluate('no', '0.75', '0.1', '0')['side_probability']);
        $charged = $math->evaluate('yes', '0.75', '0.55', '0.02', '0.01', '0.02');
        $this->assertSame('0.1675', $charged['expected_net_profit']);
        $this->assertSame('0.59', $charged['max_loss']);
    }

    #[DataProvider('invalidEconomics')]
    public function test_binary_math_refuses_floats_invalid_probabilities_and_zero_cost(array $args): void
    {
        $this->expectException(\Throwable::class);
        app(BinaryEconomics::class)->evaluate(...$args);
    }

    public static function invalidEconomics(): array
    {
        return [[['yes', 0.75, '0.55', '0.02']], [['yes', '1.01', '0.55', '0']], [['yes', '0.75', '0', '0']],
            [['no', '0.5', '-0.2', '0']], [['buy', '0.5', '0.2', '0']], [['yes', '0.5', '0.2', '0', '1', '0']]];
    }
}
