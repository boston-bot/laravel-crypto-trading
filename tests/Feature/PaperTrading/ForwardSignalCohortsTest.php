<?php

namespace Tests\Feature\PaperTrading;

use App\Models\PaperTrading\ForwardSignalCohort;
use App\Models\PaperTrading\ForwardSignalObservation;
use App\Models\PaperTrading\StrategyCycle;
use App\Models\PaperTrading\StrategySignal;
use App\Models\PaperTrading\SymbolProfile;
use App\Services\Execution\LivePolicies;
use App\Services\PaperTrading\Experiments\ForwardSignalCohorts as Service;
use App\Services\PaperTrading\SignalRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\LiveBrokerGateway;
use Tests\Support\LiveExecutionFixture as F;
use Tests\TestCase;

class ForwardSignalCohortsTest extends TestCase
{
    use RefreshDatabase;

    private function seedCohort(): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-19T14:00:00Z'));
        [$c, $signal, $policy] = F::seed(new LiveBrokerGateway);
        config(['strategy_experiments.forward_signals_enabled' => true]);
        $cohort = app(Service::class)->start($c, $c->user_id, (string) Str::uuid());
        $this->travel(1)->seconds();

        return [$c, $signal, $policy, $cohort];
    }

    /** Synthetic post-registration live evaluation over explicit immutable source evidence. */
    private function source(StrategySignal $base, array $changes = [], bool $pullback = true): StrategySignal
    {
        $profile = SymbolProfile::findOrFail($base->profile_id)->replicate();
        $p = $profile->payload;
        $p['setup'] = $pullback ? 'pullback' : 'breakout';
        $p['market']['filter'] = 'off';
        $p['market']['return'] = '-0.10';
        $p['indicators']['return'] = '0.30';
        $p['checks']['near_ema'] = true;
        $p['checks']['above_fast_sma'] = true;
        $p['entry_blockers'] = ['market_filter_off'];
        $profile->fill(['request_id' => (string) Str::uuid(), 'payload' => $p, 'input_fingerprint' => hash('sha256', json_encode($p))])->save();
        $cycle = StrategyCycle::findOrFail($base->cycle_id)->replicate();
        $cycle->fill(['position_source' => $changes['position_source'] ?? 'live', 'cycle_at' => now()->addMicroseconds(StrategyCycle::count()), 'cutoff' => now(), 'recorded_at' => now()])->save();
        $payload = $base->payload;
        $e = $payload['evidence'];
        $e['cutoff'] = now()->toImmutable()->toISOString();
        $e['cycle_id'] = $cycle->id;
        $e['profile_id'] = $profile->id;
        $e['profile_fingerprint'] = $profile->input_fingerprint;
        $payload['evidence'] = $e;
        $payload['mode'] = 'live_strategy_signal_evidence';
        $payload['result'] = SignalRules::result('wait', 'market_filter_off');
        $signal = $base->replicate();
        $signal->fill(array_replace(['cycle_id' => $cycle->id, 'profile_id' => $profile->id, 'status' => 'wait', 'reason' => 'market_filter_off', 'side' => null,
            'position_source' => 'live', 'cutoff' => now(), 'recorded_at' => now(), 'payload' => $payload,
            'input_fingerprint' => hash('sha256', json_encode($e, JSON_THROW_ON_ERROR))], $changes))->save();

        return $signal;
    }

    public function test_prospective_pairs_use_identical_evidence_and_preserve_all_broker_and_portfolio_state(): void
    {
        [$c, $base, $policy, $cohort] = $this->seedCohort();
        $source = $this->source($base);
        $breakout = $this->source($base, pullback: false);
        $before = $this->protectedCounts();
        Http::fake(fn () => throw new \RuntimeException('Cohort must not contact a provider.'));
        $service = app(Service::class);
        $this->assertSame(2, $service->record($c, $c->user_id)['recorded']);
        $pair = ForwardSignalObservation::where('signal_id', $source->id)->sole();
        $this->assertTrue($pair->payload['verified']);
        $this->assertSame('market_filter_off', $pair->payload['baseline']['reason']);
        $this->assertSame('BUY', $pair->payload['candidate']['side']);
        $this->assertSame('0.5', $pair->payload['candidate_admission']['risk_multiplier']);
        $this->assertSame($source->payload['evidence'], $pair->payload['source_evidence']);
        $this->assertSame('market_filter_off', ForwardSignalObservation::where('signal_id', $breakout->id)->sole()->payload['candidate']['reason']);
        $this->assertSame(0, $service->record($c, $c->user_id)['recorded']);
        $report = $service->report($c, $c->user_id);
        $this->assertSame(1, $report['additional_entry_observations']);
        $this->assertFalse($report['portfolio_simulation']);
        $this->assertFalse($report['performance_checkpoint_started']);
        $this->assertSame($policy->payload, $cohort->definition['live_policy']['payload']);
        $this->assertSame($before, $this->protectedCounts());
        Http::assertNothingSent();
        $raw = DB::table('mcp_forward_signal_observations')->where('id', $pair->id)->value('payload');
        $this->assertStringNotContainsString('source_evidence', $raw);
        $this->assertStringNotContainsString('sleeve_capital', DB::table('mcp_forward_signal_cohorts')->value('definition'));
    }

    public function test_old_future_paper_and_other_scope_records_never_enter_the_sample(): void
    {
        [$c, $base, , $cohort] = $this->seedCohort();
        $this->source($base, ['cutoff' => $cohort->started_at->subSecond()]);
        $this->source($base, ['cutoff' => now()->addHour(), 'recorded_at' => now()->addHour()]);
        $this->source($base, ['position_source' => 'paper']);
        $other = $this->source($base);
        // Test-only corruption via query builder; a wrong account's source must never be borrowed.
        DB::table('mcp_strategy_cycles')->where('id', $other->cycle_id)->update(['scope' => str_repeat('0', 64)]);
        $this->assertSame(0, app(Service::class)->record($c, $c->user_id)['recorded']);
        $this->assertSame([], app(Service::class)->report($c, $c->user_id)['observed_dates']);
    }

    public function test_stale_membership_and_fingerprints_remain_unverified_not_additional_entries(): void
    {
        [$c, $base] = $this->seedCohort();
        $this->source($base, ['input_fingerprint' => str_repeat('0', 64)]);
        $this->travel(31)->minutes();
        $this->source($base);
        app(Service::class)->record($c, $c->user_id);
        $report = app(Service::class)->report($c, $c->user_id);
        $this->assertSame(2, $report['unverified']);
        $this->assertSame(0, $report['additional_entry_observations']);
        $this->assertSame(['paired_evidence_unverified' => 2], $report['candidate_reasons']);
    }

    public function test_registration_is_idempotent_and_cannot_reset_the_sample(): void
    {
        [$c, , , $cohort] = $this->seedCohort();
        $this->assertSame($cohort->id, app(Service::class)->start($c, $c->user_id, $cohort->request_id)->id);
        $this->expectException(HttpException::class);
        app(Service::class)->start($c, $c->user_id, (string) Str::uuid());
    }

    public function test_a_policy_change_stops_recording_without_rewriting_the_frozen_policy(): void
    {
        [$c, $base, $policy, $cohort] = $this->seedCohort();
        $this->source($base);
        app(LivePolicies::class)->apply($c, $c->user_id, 1, (string) Str::uuid(), array_replace(array_intersect_key($policy->payload, array_flip(LivePolicies::FIELDS)), ['max_open_positions' => 12]));
        $this->assertSame('live_policy_changed', app(Service::class)->report($c, $c->user_id)['incompatibility']);
        try {
            app(Service::class)->record($c, $c->user_id);
            $this->fail('Changed policy accepted.');
        } catch (HttpException $e) {
            $this->assertStringContainsString('live_policy_changed', $e->getMessage());
        }
        $this->assertSame($policy->payload, $cohort->fresh()->definition['live_policy']['payload']);
        $this->assertSame(0, ForwardSignalObservation::count());
    }

    public function test_disabled_gate_and_operator_authorization_protect_commands(): void
    {
        [$c] = $this->seedCohort();
        config(['strategy_experiments.forward_signals_enabled' => false]);
        $this->artisan('mcp:forward-signals', ['action' => 'record', '--account' => (string) $c->id])->assertFailed();
        $this->artisan('mcp:forward-signals', ['action' => 'report', '--account' => (string) $c->id])->assertSuccessful();
        $this->artisan('mcp:forward-signals', ['action' => 'start', '--account' => (string) $c->id, '--request' => (string) Str::uuid()])->assertFailed();
        config(['mcp.operator_emails' => []]);
        $this->artisan('mcp:forward-signals', ['--account' => (string) $c->id])->assertFailed();
        $this->assertSame(1, ForwardSignalCohort::count());
    }

    public function test_database_rejects_changes_to_immutable_observations(): void
    {
        [$c, $base] = $this->seedCohort();
        $this->source($base);
        app(Service::class)->record($c, $c->user_id);
        $this->expectException(QueryException::class);
        DB::table('mcp_forward_signal_observations')->update(['fingerprint' => str_repeat('0', 64)]);
    }

    private function protectedCounts(): array
    {
        return array_map(fn ($table) => DB::table($table)->count(), ['mcp_execution_intents', 'mcp_paper_sim_orders', 'mcp_execution_policies', 'mcp_strategy_watchlist_reads']);
    }
}
