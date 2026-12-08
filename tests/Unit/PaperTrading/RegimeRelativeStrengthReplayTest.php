<?php

namespace Tests\Unit\PaperTrading;

use App\Services\PaperTrading\Experiments\RegimeRelativeStrength as R;
use App\Services\PaperTrading\SignalParameters;
use App\Services\PaperTrading\StrategyReplay;
use App\Support\Mcp\Decimal;
use Tests\Support\IntradayReplayFixture as F;
use Tests\TestCase;

class RegimeRelativeStrengthReplayTest extends TestCase
{
    private function data(): array
    {
        $data = F::data();
        $closes = [...array_map(fn ($i) => 4450 + $i * 22, range(0, 269)), ...array_map(fn ($i) => 10368 - 50 * $i, range(1, 5))];
        $money = fn ($c) => (string) Decimal::from((string) $c)->dividedBy(Decimal::from('100'), 2);
        foreach (['DEMO', 'SPY'] as $symbol) {
            $rows = $data['daily_reads'][$symbol]['bars'];
            foreach ($rows as $i => &$bar) {
                $c = $symbol === 'DEMO' ? $closes[$i] : 40000 - 10 * $i;
                $bar = [$bar[0], $money($c), $money($c + 50), $money($c - 50), $money($c), '500000', $money($c), '1200'];
            }
            unset($bar);
            $data['daily_reads'][$symbol]['bars'] = $rows;
        }
        foreach ([0, 1] as $i) {
            $data['frames'][$i]['quotes']['DEMO'] = F::quote($data['frames'][$i]['at'], '101.70', '101.80');
        }

        return $data;
    }

    public function test_quote_engine_uses_half_risk_at_acceptance_and_fill_and_retains_stop_exits(): void
    {
        $engine = app(StrategyReplay::class);
        $p = SignalParameters::current()['values'];
        $settings = array_replace(F::settings(), ['risk_per_trade_pct' => '0.25']);
        $data = $this->data();
        $baseline = $engine->runQuotes($data, $p, $settings, '10000');
        $this->assertSame([], $baseline['orders']);
        $candidate = $engine->runQuotes($data, $p + ['entry_variant' => R::ID], $settings, '10000');
        // Independent control: the legacy unfiltered engine at exactly half the risk must produce identical fills.
        $half = $engine->runQuotes($data, $p + ['market_filter_required' => false], array_replace($settings, ['risk_per_trade_pct' => '0.125']), '10000');
        $this->assertNotEmpty($candidate['fills'], json_encode([$candidate['profiles'], $candidate['events']]));
        $this->assertSame($half['fills'], $candidate['fills']);
        $this->assertSame($half['final_equity'], $candidate['final_equity']);
        $this->assertSame('initial_stop_hit', $candidate['trades'][0]['reason']);
        $this->assertSame('0.5', $candidate['orders'][0]['research_admission']['risk_multiplier']);
        $this->assertSame(false, $candidate['research_protocol']['forward_cohort']);
        $this->assertContains('historical_earnings_blackout_assumed_clear', $candidate['limitations']);
        $this->assertSame($candidate, $engine->runQuotes($data, $p + ['entry_variant' => R::ID], $settings, '10000'));
    }

    public function test_market_on_has_identical_fills_to_baseline_and_breakouts_stay_blocked_when_off(): void
    {
        $engine = app(StrategyReplay::class);
        $p = SignalParameters::current()['values'];
        $settings = F::settings();
        $data = F::data();
        $base = $engine->runQuotes($data, $p, $settings, '10000');
        $candidate = $engine->runQuotes($data, $p + ['entry_variant' => R::ID], $settings, '10000');
        $this->assertNotEmpty($base['fills']);
        $this->assertSame($base['fills'], $candidate['fills']);
        $last = array_key_last($data['daily_reads']['SPY']['bars']);
        $data['daily_reads']['SPY']['bars'][$last][4] = '200';
        $this->assertSame([], $engine->runQuotes($data, $p + ['entry_variant' => R::ID], $settings, '10000')['orders']);
    }

    public function test_small_account_fractional_market_fills_use_half_risk_without_doubling_it_on_recheck(): void
    {
        $engine = app(StrategyReplay::class);
        $p = SignalParameters::current()['values'];
        $settings = array_replace(F::settings(), ['allow_fractional' => true, 'slippage_bps' => '10', 'risk_per_trade_pct' => '0.25', 'max_position_pct' => '10']);
        $candidate = $engine->runQuotes($this->data(), $p + ['entry_variant' => R::ID], $settings, '500');
        $half = $engine->runQuotes($this->data(), $p + ['market_filter_required' => false], array_replace($settings, ['risk_per_trade_pct' => '0.125']), '500');
        $this->assertNotEmpty($candidate['fills']);
        $this->assertSame('market', $candidate['orders'][0]['type']);
        $this->assertSame($half['fills'], $candidate['fills']);
        $this->assertSame($half['final_equity'], $candidate['final_equity']);
        $this->assertSame('initial_stop_hit', $candidate['trades'][0]['reason']);
    }

    public function test_exception_never_bypasses_quote_freshness_spread_or_chase_rules(): void
    {
        $engine = app(StrategyReplay::class);
        $p = SignalParameters::current()['values'] + ['entry_variant' => R::ID];
        foreach (['stale', 'spread', 'chase'] as $case) {
            $data = $this->data();
            $data['frames'] = [$data['frames'][0]];
            $q = &$data['frames'][0]['quotes']['DEMO'];
            match ($case) {
                'stale' => $q['timestamp_ns'] = '2026-10-19T13:44:00Z',
                'spread' => $q['bid'] = '99',
                'chase' => [$q['bid'], $q['ask']] = ['109.90', '110'],
            };
            $result = $engine->runQuotes($data, $p, F::settings(), '10000');
            $this->assertSame([], $result['orders'], $case);
            $this->assertSame(match ($case) {
                'stale' => 'historical_quote_unavailable', 'spread' => 'eligibility_threshold_failed', 'chase' => 'maximum_chase_exceeded',
            }, $result['events'][0]['reason']);
            unset($q);
        }
    }

    public function test_daily_and_crypto_approximation_cannot_silently_ignore_the_named_variant(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(StrategyReplay::class)->run([], [], SignalParameters::current()['values'] + ['entry_variant' => R::ID], F::settings(), '500');
    }
}
