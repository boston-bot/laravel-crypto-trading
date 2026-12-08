<?php

namespace Tests\Feature\PredictionMarkets;

use App\Models\Kalshi\KalshiConnection;
use App\Models\User;
use App\Services\Kalshi\KalshiDecisionHistory;
use App\Services\PredictionMarkets\KalshiCpiMarketDataProvider;
use App\Services\PredictionMarkets\MarketIngestion;
use App\Services\PredictionMarkets\ProspectiveResearch;
use App\Services\PredictionMarkets\ResearchEvidence;
use Carbon\CarbonImmutable;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\KalshiMarketDataFixture;
use Tests\TestCase;

class ProspectiveResearchTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private int $connection;

    private int $decision;

    private int $snapshot;

    private int $evidence;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-06T18:00:10.123456Z');
        $this->actor = User::factory()->create();
        config(['mcp.operator_emails' => [$this->actor->email], 'prediction_markets.enabled' => true,
            'prediction_markets.market_observations_enabled' => true, 'prediction_markets.prospective_research_enabled' => true]);
        Http::swap((new Factory)->preventStrayRequests());
        Http::fake([
            'external-api.kalshi.com/*' => Http::response(['markets' => [KalshiMarketDataFixture::market()], 'cursor' => '']),
            'api.bls.gov/*' => Http::response(json_decode(file_get_contents(resource_path('fixtures/prediction-markets/cpi-evidence.json')), true)),
        ]);
        app(MarketIngestion::class)->ingest($this->actor, app(KalshiCpiMarketDataProvider::class));
        app(ResearchEvidence::class)->collect($this->actor, false);
        $this->snapshot = DB::table('pm_snapshots')->sole()->id;
        $this->evidence = DB::table('pm_evidence')->sole()->id;
        $this->connection = KalshiConnection::create(['user_id' => $this->actor->id, 'environment' => 'production', 'state' => 'bound',
            'scope' => hash('sha256', 'SYNTHETIC'.Str::uuid()), 'credentials' => ['key_id' => 'SYNTHETIC', 'pem' => 'SYNTHETIC'], 'created_at' => now()])->id;
        $this->decision = app(KalshiDecisionHistory::class)->record($this->actor, $this->connection, (string) Str::uuid(), [
            'kind' => 'owner_note', 'recommendation' => 'SYNTHETIC research only', 'owner_choice' => 'Continue provisionally',
            'reason' => 'SYNTHETIC test', 'source_at' => null, 'occurred_at' => null, 'provenance' => 'SYNTHETIC test',
            'original_signal_ids' => [], 'execution_outcome' => 'no_order_submitted']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function register(?string $id = null, bool $dry = false): array
    {
        return app(ProspectiveResearch::class)->register($this->actor, $id ?? (string) Str::uuid(), $this->connection, $this->decision, true, $dry);
    }

    private function capture(string $study, ?string $id = null, bool $withoutEvidence = false): array
    {
        return app(ProspectiveResearch::class)->capture($this->actor, $id ?? (string) Str::uuid(), $study, $this->snapshot, $withoutEvidence ? null : $this->evidence);
    }

    public function test_unqualified_forward_forecast_retains_assumptions_sources_and_no_orders(): void
    {
        $study = $this->register();
        $result = $this->capture($study['request_id']);
        $this->assertSame('recorded_provisional_forecast', $result['projection']['status']);
        $this->assertNotNull($result['projection']['forecast']['p_yes']);
        $this->assertSame('0.017400', $result['projection']['indicative_unit_costs']['yes']['assumed_net_fee']);
        $this->assertNotNull($result['projection']['indicative_unit_costs']['yes']['conditional_economics']);
        $this->assertFalse($result['qualification_verified']);
        $this->assertFalse($result['eligible_for_paper']);
        $this->assertFalse($result['execution_authorized']);
        $this->assertFalse($result['projection']['assumptions']['qualification_required_for_capture']);
        $this->assertContains('GOVERNING_TERMS_UNRESOLVED', $result['projection']['quality_reasons']);
        $this->assertNull($result['projection']['pnl']);
        $this->assertNull($result['projection']['order_intent']);
        $this->assertSame(DB::table('pm_snapshots')->sole()->source_hash, $result['frozen_inputs']['snapshot_source_hash']);
        $this->assertSame(DB::table('pm_evidence')->sole()->source_hash, $result['frozen_inputs']['evidence_source_hash']);
        $this->assertSame($result, app(ProspectiveResearch::class)->show($this->actor, $result['request_id']));
        foreach (['pm_paper_orders', 'pm_forecasts', 'mcp_execution_intents', 'kalshi_policy_versions'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        Http::assertSentCount(2);
    }

    public function test_repeated_requests_preserve_original_times_and_frozen_cost_policy(): void
    {
        $id = (string) Str::uuid();
        $study = $this->register($id);
        config(['prediction_markets.kalshi_fee_model.taker_coefficient' => '0.09']);
        CarbonImmutable::setTestNow('2026-12-06T18:00:20Z');
        $this->assertSame($study, $this->register(strtoupper($id)));
        $captureId = (string) Str::uuid();
        $capture = $this->capture($id, $captureId);
        CarbonImmutable::setTestNow('2026-12-06T19:00:20Z');
        $this->assertSame($capture, $this->capture($id, $captureId));
        $this->assertSame('0.017400', $capture['projection']['indicative_unit_costs']['yes']['assumed_net_fee']);
        $this->assertDatabaseCount('pm_data_requests', 2);
        $this->assertDatabaseCount('pm_data_results', 2);
    }

    public function test_missing_or_stale_data_records_abstention_and_stale_quotes_have_no_cost_estimate(): void
    {
        $study = $this->register()['request_id'];
        $missing = $this->capture($study, withoutEvidence: true);
        $this->assertSame('recorded_abstention', $missing['projection']['status']);
        $this->assertContains('EVIDENCE_UNAVAILABLE', $missing['projection']['quality_reasons']);
        CarbonImmutable::setTestNow('2026-12-06T18:01:11Z');
        $staleQuote = $this->capture($study);
        $this->assertNotNull($staleQuote['projection']['forecast']['p_yes']);
        $this->assertNull($staleQuote['projection']['indicative_unit_costs']['yes']['assumed_net_fee']);
        CarbonImmutable::setTestNow('2026-12-06T18:05:11Z');
        $stale = $this->capture($study);
        $this->assertContains('EVIDENCE_RECEIPT_STALE', $stale['projection']['quality_reasons']);
        $this->assertNull($stale['projection']['forecast']['p_yes']);
    }

    public function test_retrospective_is_encrypted_and_appended_without_rewriting_the_original(): void
    {
        $original = $this->capture($this->register()['request_id']);
        $before = DB::table('pm_data_results')->get()->toJson();
        CarbonImmutable::setTestNow('2026-12-07T18:00:10Z');
        $id = (string) Str::uuid();
        $note = 'SYNTHETIC later written clarification with private details';
        $review = app(ProspectiveResearch::class)->retrospective($this->actor, $id, $original['request_id'], $note, '2026-12-05T18:00:00Z');
        $this->assertSame($original['record_fingerprint'], $review['inputs']['original_fingerprint']);
        $this->assertSame($original['projection']['as_of'], $review['original_forecast_as_of']);
        $this->assertSame($note, Crypt::decryptString($review['review_note_encrypted']));
        $this->assertStringNotContainsString($note, DB::table('pm_data_results')->get()->toJson());
        $this->assertStringNotContainsString($note, DB::table('pm_data_requests')->get()->toJson());
        $this->assertSame($before, DB::table('pm_data_results')->orderBy('id')->limit(2)->get()->toJson());
        $this->assertSame($review, app(ProspectiveResearch::class)->retrospective($this->actor, $id, $original['request_id'], $note, '2026-12-05T18:00:00Z'));
        $this->assertSame($original, app(ProspectiveResearch::class)->show($this->actor, $original['request_id']));
        $this->artisan('prediction:prospective', ['action' => 'show', '--actor' => $this->actor->id, '--request' => $id])->doesntExpectOutputToContain($note)->assertSuccessful();
    }

    public function test_disabled_gate_and_missing_acceptance_prevent_registration(): void
    {
        foreach ([false, true] as $accept) {
            config(['prediction_markets.prospective_research_enabled' => ! $accept]);
            try {
                app(ProspectiveResearch::class)->register($this->actor, (string) Str::uuid(), $this->connection, $this->decision, $accept);
                $this->fail('Unauthorized registration accepted');
            } catch (RuntimeException) {
                $this->assertDatabaseCount('pm_data_requests', 0);
            }
        }
    }

    public function test_dry_run_does_not_write_and_invalid_request_is_refused(): void
    {
        $this->assertSame('dry_run', $this->register(dry: true)['status']);
        $this->assertDatabaseCount('pm_data_requests', 0);
        $this->expectException(RuntimeException::class);
        $this->register('not-a-uuid', true);
    }

    public function test_existing_records_can_be_read_after_gates_close_and_connection_disconnects(): void
    {
        $original = $this->capture($this->register()['request_id']);
        config(['prediction_markets.enabled' => false, 'prediction_markets.prospective_research_enabled' => false]);
        KalshiConnection::whereKey($this->connection)->update(['state' => 'disconnected']);
        $this->assertSame($original, app(ProspectiveResearch::class)->show($this->actor, $original['request_id']));
        $this->expectException(RuntimeException::class);
        $this->capture($original['inputs']['study']);
    }

    public function test_changed_request_inputs_cannot_reuse_a_capture_identity(): void
    {
        $study = $this->register()['request_id'];
        $id = (string) Str::uuid();
        $this->capture($study, $id);
        $this->expectException(RuntimeException::class);
        $this->capture($study, $id, true);
    }

    public function test_future_source_times_and_inapplicable_cli_options_are_refused(): void
    {
        $original = $this->capture($this->register()['request_id']);
        $this->artisan('prediction:prospective', ['action' => 'show', '--actor' => $this->actor->id, '--request' => $original['request_id'], '--accept-provisional' => true])->assertFailed();
        $this->expectException(RuntimeException::class);
        app(ProspectiveResearch::class)->retrospective($this->actor, (string) Str::uuid(), $original['request_id'], 'SYNTHETIC', '2026-12-08T18:00:00Z');
    }

    public function test_other_operators_cannot_read_or_use_owned_study(): void
    {
        $study = $this->register()['request_id'];
        $other = User::factory()->create();
        config(['mcp.operator_emails' => [$this->actor->email, $other->email]]);
        $this->expectException(RecordsNotFoundException::class);
        app(ProspectiveResearch::class)->show($other, $study);
    }

    public function test_future_snapshot_refused_without_guessing_a_result(): void
    {
        $study = $this->register()['request_id'];
        CarbonImmutable::setTestNow('2026-12-06T18:00:09Z');
        $this->expectException(RuntimeException::class);
        $this->capture($study);
    }

    public function test_closed_market_records_abstention_with_no_unit_economics(): void
    {
        $study = $this->register()['request_id'];
        CarbonImmutable::setTestNow('2026-12-11T18:00:10Z');
        $result = $this->capture($study);
        $this->assertContains('MARKET_CLOSED_OR_UNAVAILABLE', $result['projection']['quality_reasons']);
        $this->assertNull($result['projection']['forecast']['p_yes']);
        $this->assertNull($result['projection']['indicative_unit_costs']['yes']['conditional_economics']);
    }

    public function test_gate_closure_after_claim_leaves_an_interrupted_request_that_is_not_replayed(): void
    {
        $study = $this->register()['request_id'];
        $id = (string) Str::uuid();
        DB::listen(function ($query) {
            if (str_starts_with(strtolower($query->sql), 'insert into "pm_data_requests"')) {
                config(['prediction_markets.prospective_research_enabled' => false]);
            }
        });
        try {
            $this->capture($study, $id);
            $this->fail('Closed research gate ignored');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('pm_data_results', 1);
        }
        config(['prediction_markets.prospective_research_enabled' => true]);
        $this->assertSame('pending_or_interrupted', $this->capture($study, $id)['status']);
        $this->assertDatabaseCount('pm_data_results', 1);
    }

    public function test_synthetic_evidence_cannot_be_labeled_as_a_real_prospective_observation(): void
    {
        $study = $this->register()['request_id'];
        app(ResearchEvidence::class)->collect($this->actor, true);
        $synthetic = DB::table('pm_evidence')->where('provider', 'synthetic_cpi_v1')->sole()->id;
        $this->expectException(RecordsNotFoundException::class);
        app(ProspectiveResearch::class)->capture($this->actor, (string) Str::uuid(), $study, $this->snapshot, $synthetic);
    }
}
