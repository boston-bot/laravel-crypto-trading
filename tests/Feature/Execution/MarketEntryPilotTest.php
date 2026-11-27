<?php

namespace Tests\Feature\Execution;

use App\Services\Execution\LivePolicies;
use App\Services\Execution\MarketEntryPolicy as P;
use App\Services\Execution\SubmissionChecks;
use App\Services\PaperTrading\PaperMarketReferences;
use App\Services\PaperTrading\StrategySignals;
use App\Services\PaperTrading\SymbolProfiles;
use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\AlpacaReferenceFixture as A;
use Tests\Support\LiveBrokerGateway;
use Tests\Support\LiveExecutionFixture as F;
use Tests\Support\SignalExecutionFixture;
use Tests\Support\StrategySignalFixture;
use Tests\TestCase;

class MarketEntryPilotTest extends TestCase
{
    use RefreshDatabase;

    private function ready(string $mode = P::PILOT): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-19T14:00:00Z'));
        [$c, $old, $policy] = F::seed(new LiveBrokerGateway, ['market_entry_mode' => $mode, 'risk_per_trade_pct' => '0.25',
            'sleeve_capital' => '500', 'max_order_notional' => '25', 'max_position_pct' => '10']);
        config(['mcp.live_automation_enabled' => true, 'mcp.live_exit_signals_enabled' => true]);
        $closes = [...array_map(fn ($i) => 4450 + $i * 22, range(0, 269)), ...array_map(fn ($i) => 10368 - 50 * $i, range(1, 5))];
        A::fake(fn () => A::body(['DEMO' => A::series($closes), 'SPY' => A::series(array_map(fn ($i) => 40000 - 10 * $i, range(0, 274)))]), ['DEMO' => A::asset('DEMO')]);
        app(PaperMarketReferences::class)->collect($c, $c->user_id, [], (string) Str::uuid());
        app(SymbolProfiles::class)->record($c, $c->user_id, ['DEMO'], (string) Str::uuid());
        SignalExecutionFixture::quote($c, '101.70', '101.80', patch: ['execution_reads.tradability.fields.fractional_tradability' => 'tradable']);
        $signal = app(StrategySignals::class)->recordLive($c, $c->user_id, ['DEMO'])->sole();

        return [$c, $signal, $policy, $old];
    }

    public function test_weak_market_live_pullback_pins_half_risk_and_boundary_refuses_full_risk_size(): void
    {
        [$c, $signal, $policy] = $this->ready();
        $this->assertSame('BUY', $signal->side, json_encode($signal->payload));
        $this->assertSame('0.125000000000000000', $signal->payload['evidence']['report']['market_entry']['effective_risk_per_trade_pct']);
        $checks = app(SubmissionChecks::class);
        $plan = $checks->plan($c, $signal);
        $this->assertNull($plan['reason'], json_encode($plan));
        $this->assertSame('0.5', $plan['evidence']['market_entry']['risk_multiplier']);
        $this->assertSame('0.625000000000000000', $plan['evidence']['sizing']['risk_budget']);
        $this->assertSame($policy->fingerprint, $plan['draft']['policy_fingerprint']);
        $intent = F::stage($c, $signal);
        $this->assertNull($checks->reason($c, $intent));
        $larger = (string) Decimal::from($plan['draft']['quantity'])->plus(Decimal::from('0.000001'));
        $oversized = $intent->replicate()->fill(['request_id' => (string) Str::uuid()]);
        // Assess the actual immutable intent through an in-memory altered proposal; never mutate broker evidence.
        $oversized->id = $intent->id;
        $oversized->payload = array_replace($intent->payload, ['quantity' => $larger]);
        $this->assertSame('live_size_exceeded', $checks->reason($c, $oversized));
        $this->assertFalse(config('mcp.brokerage_writes_enabled'));
    }

    public function test_strict_mode_keeps_market_veto_and_rollback_invalidates_pilot_intent(): void
    {
        [$c, $signal, $policy] = $this->ready(P::STRICT);
        $this->assertSame('market_filter_off', $signal->reason);
        $this->assertNull($signal->side);
        $new = app(LivePolicies::class)->apply($c, $c->user_id, 1, (string) Str::uuid(), ['market_entry_mode' => P::PILOT] + array_diff_key($policy->payload, ['cost_schedule' => true]));
        $this->travel(5)->minutes();
        F::sync($c, new LiveBrokerGateway);
        SignalExecutionFixture::quote($c, '101.70', '101.80', patch: ['execution_reads.tradability.fields.fractional_tradability' => 'tradable']);
        $pilot = app(StrategySignals::class)->recordLive($c, $c->user_id, ['DEMO'])->sole();
        $this->assertSame('BUY', $pilot->side);
        $intent = F::stage($c, $pilot);
        app(LivePolicies::class)->apply($c, $c->user_id, $new->version, (string) Str::uuid(), ['market_entry_mode' => P::STRICT] + array_diff_key($new->payload, ['cost_schedule' => true]));
        $this->assertSame('live_policy_changed', app(SubmissionChecks::class)->reason($c, $intent));
    }

    public function test_new_policy_never_adopts_an_old_paper_signal(): void
    {
        [$c, $current, , $old] = $this->ready();
        // Even proposing the current profile cannot turn old paper evidence into a live-policy signal.
        $old->profile_id = $current->profile_id;
        $this->assertSame('live_entry_policy_evidence_changed', app(SubmissionChecks::class)->plan($c, $old)['reason']);
    }

    public function test_pilot_rechecks_new_earnings_at_submission(): void
    {
        [$c, $signal] = $this->ready();
        $intent = F::stage($c, $signal);
        $this->travel(1)->seconds();
        StrategySignalFixture::earnings($c, [['DEMO', 2026, 3, '2026-10-20', 'am', false, null, null]]);
        $this->assertSame('entry_earnings_blocked_or_unknown', app(SubmissionChecks::class)->reason($c, $intent));
    }
}
