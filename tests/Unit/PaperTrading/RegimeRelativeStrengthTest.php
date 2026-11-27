<?php

namespace Tests\Unit\PaperTrading;

use App\Services\PaperTrading\Experiments\RegimeRelativeStrength as R;
use App\Services\PaperTrading\ResearchVariants;
use App\Services\PaperTrading\SignalParameters;
use App\Services\PaperTrading\SignalRules;
use PHPUnit\Framework\TestCase;

class RegimeRelativeStrengthTest extends TestCase
{
    private function profile(): array
    {
        return ['status' => 'complete', 'setup' => 'pullback', 'earnings' => ['status' => 'pass'], 'market' => ['symbol' => 'SPY', 'filter' => 'off', 'return' => '-0.15'],
            'indicators' => ['return' => '-0.05'], 'checks' => array_fill_keys(['uptrend', 'relative_strength', 'volatility', 'near_ema', 'above_fast_sma'], true)];
    }

    private function parameters(): array
    {
        return SignalParameters::current()['values'] + ['entry_variant' => R::ID];
    }

    public function test_exact_ten_percentage_point_boundary_and_half_risk_without_mutating_caps(): void
    {
        $profile = $this->profile();
        $p = $this->parameters();
        R::validate($p);
        $this->assertSame(['blocked' => false, 'risk_multiplier' => '0.5'], R::admission($profile, $p));
        $profile['indicators']['return'] = '-0.050000000000000001';
        $this->assertTrue(R::admission($profile, $p)['blocked']);
        $settings = ['risk_per_trade_pct' => '0.25', 'max_position_pct' => '10', 'max_open_positions' => 12];
        $this->assertSame(['risk_per_trade_pct' => '0.125000000000000000', 'max_position_pct' => '10', 'max_open_positions' => 12], R::sizingSettings($this->profile(), $p, $settings));
        $this->assertSame('0.25', $settings['risk_per_trade_pct']);
    }

    public function test_unknown_or_incomplete_evidence_never_grants_an_exception(): void
    {
        foreach (['market', 'status', 'setup', 'benchmark', 'return', 'float_return', 'missing_check', 'failed_check', 'earnings', 'unknown_earnings', 'other_blocker'] as $case) {
            $profile = $this->profile();
            match ($case) {
                'market' => $profile['market']['filter'] = null,
                'status' => $profile['status'] = 'unavailable',
                'setup' => $profile['setup'] = 'breakout',
                'benchmark' => $profile['market']['symbol'] = 'QQQ',
                'return' => $profile['indicators']['return'] = null,
                'float_return' => $profile['indicators']['return'] = -0.05,
                'missing_check' => $profile['checks'] = [],
                'failed_check' => $profile['checks']['volatility'] = false,
                'earnings' => $profile['earnings']['status'] = 'blocked',
                'unknown_earnings' => $profile['earnings'] = [],
                'other_blocker' => $profile['entry_blockers'] = ['earnings_blackout'],
            };
            $this->assertTrue(R::admission($profile, $this->parameters())['blocked'], $case);
        }
    }

    public function test_market_on_and_absent_variant_preserve_baseline_behavior(): void
    {
        $baseline = SignalParameters::current()['values'];
        $profile = $this->profile();
        $this->assertTrue(R::admission($profile, $baseline)['blocked']);
        $this->assertTrue(SignalRules::marketFilterBlocks($profile, $this->parameters())); // live gate never consumes the research selector
        $profile['market']['filter'] = 'on';
        $this->assertSame(['blocked' => false, 'risk_multiplier' => '1'], R::admission($profile, $this->parameters()));
        $settings = ['risk_per_trade_pct' => '0.25'];
        $this->assertSame($settings, R::sizingSettings($profile, $this->parameters(), $settings));
        $this->assertArrayNotHasKey('entry_variant', $baseline);
        $this->assertSame(['entry_variant' => R::ID], ResearchVariants::parameters(['entry_variant' => R::ID]));
    }

    public function test_altering_the_fixed_hypothesis_is_rejected_even_for_direct_replay_calls(): void
    {
        foreach (['benchmark_symbol' => 'QQQ', 'relative_strength_sessions' => 63, 'max_chase_atr' => '2', 'market_filter_required' => false, 'entry_variant' => 'unknown'] as $key => $value) {
            try {
                R::validate(array_replace($this->parameters(), [$key => $value]));
                $this->fail('Accepted changed protocol: '.$key);
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('unchanged baseline', $e->getMessage());
            }
        }
    }
}
