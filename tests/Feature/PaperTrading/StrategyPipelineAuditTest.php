<?php

namespace Tests\Feature\PaperTrading;

use App\Models\PaperTrading\StrategyCycle;
use App\Services\PaperTrading\StrategyPipelineAudit;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\LiveBrokerGateway;
use Tests\Support\LiveExecutionFixture as F;
use Tests\TestCase;

class StrategyPipelineAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_uses_only_scoped_recorded_live_observations_without_writes_or_network(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-19T14:00:00Z'));
        [$c, $base] = F::seed(new LiveBrokerGateway);
        $original = StrategyCycle::findOrFail($base->cycle_id);
        foreach ([['status' => 'unavailable', 'reason' => 'eligibility_unavailable'],
            ['status' => 'wait', 'reason' => 'market_filter_off'],
            ['status' => 'signal', 'reason' => 'wrong_scope'], ['status' => 'signal', 'reason' => 'future']] as $n => $patch) {
            $cycle = $original->replicate()->fill(['position_source' => 'live', 'cycle_at' => now()->addMicroseconds($n + 1),
                'scope' => $n === 2 ? str_repeat('0', 64) : $original->scope,
                'recorded_at' => $n === 3 ? now()->addHour() : now()]);
            $cycle->save();
            $signal = $base->replicate()->fill($patch + ['cycle_id' => $cycle->id, 'position_source' => 'live',
                'side' => $patch['status'] === 'signal' ? 'BUY' : null,
                'recorded_at' => $n === 3 ? now()->addHour() : now(),
                'payload' => ['evidence' => ['report' => ['eligibility' => ['checks' => $n === 0 ? [
                    'price' => ['status' => 'unavailable', 'reason' => 'fresh_quote_unavailable'],
                    'spread' => ['status' => 'unavailable', 'reason' => 'fresh_quote_unavailable'],
                ] : []]]]]]);
            $signal->save();
        }
        $before = [DB::table('mcp_strategy_signals')->count(), DB::table('mcp_execution_intents')->count(), DB::table('mcp_strategy_watchlist_reads')->count()];
        Http::fake(fn () => throw new \RuntimeException('Audit must never contact a provider.'));
        $report = app(StrategyPipelineAudit::class)->report($c, now()->toImmutable()->subHour(), now()->toImmutable());
        $this->assertSame(2, $report['live']['evaluations']);
        $this->assertSame(['DEMO'], $report['live']['symbols']);
        $this->assertSame(['2026-10-19'], $report['live']['recorded_days']);
        $this->assertSame(['unavailable:eligibility_unavailable' => 1, 'wait:market_filter_off' => 1], $report['live']['outcomes']);
        $this->assertSame(1, $report['live']['eligibility_failures']['fresh_quote_unavailable']['evaluations']);
        $this->assertSame('unknown_external_task_reports_not_ingested', $report['research_discovery_coverage']);
        $this->assertSame($before, [DB::table('mcp_strategy_signals')->count(), DB::table('mcp_execution_intents')->count(), DB::table('mcp_strategy_watchlist_reads')->count()]);
        Http::assertNothingSent();
        $this->travel(40)->minutes();
        $stale = app(StrategyPipelineAudit::class)->report($c, now()->toImmutable()->subHour(), now()->toImmutable());
        $this->assertFalse($stale['watchlist']['within_30_minutes_at_cutoff']);
        $this->assertNotNull($stale['watchlist']['revision_id']);
    }

    public function test_command_rejects_other_owners_future_windows_and_ambiguous_dates(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-19T14:00:00Z'));
        [$c] = F::seed(new LiveBrokerGateway);
        $this->artisan('mcp:strategy-audit', ['--account' => $c->id, '--from' => '2026-10-19'])->assertFailed();
        $this->artisan('mcp:strategy-audit', ['--account' => $c->id, '--until' => '2026-10-20T14:00:00Z'])->assertFailed();
        $this->artisan('mcp:strategy-audit', ['--account' => $c->id, '--from' => '2026-09-01T14:00:00Z'])->assertFailed();
        config(['mcp.operator_emails' => []]);
        $this->artisan('mcp:strategy-audit', ['--account' => $c->id])->assertFailed();
    }
}
