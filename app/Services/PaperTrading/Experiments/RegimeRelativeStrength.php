<?php

declare(strict_types=1);

namespace App\Services\PaperTrading\Experiments;

use App\Services\PaperTrading\SignalParameters;
use App\Services\PaperTrading\SignalRules;
use App\Support\Mcp\Decimal;
use Brick\Math\RoundingMode;

/** REGIME-RS-001 research admission for replay/independent forward paper. Live rules never consume this selector. */
final class RegimeRelativeStrength
{
    public const ID = 'regime_rs_001';

    public const VERSION = 'regime_rs_001_v1';

    public static function enabled(array $p): bool
    {
        return ($p['entry_variant'] ?? null) === self::ID;
    }

    public static function validate(array $p): void
    {
        if (! array_key_exists('entry_variant', $p)) {
            return;
        }
        // One preregistered hypothesis, not a combinatorial parameter search.
        $baseline = SignalParameters::current()['values'];
        $actual = $p;
        unset($actual['entry_variant']);
        ksort($baseline);
        ksort($actual);
        if (! self::enabled($p) || $actual !== $baseline || $p['benchmark_symbol'] !== 'SPY' || $p['relative_strength_sessions'] !== 126) {
            throw new \InvalidArgumentException('REGIME-RS-001 requires unchanged baseline signal parameters.');
        }
    }

    /** Return fractions are unitless: 0.10 is ten percentage points, not ten percent of SPY's return. */
    public static function admission(array $profile, array $p): array
    {
        $base = ['blocked' => SignalRules::marketFilterBlocks($profile, $p), 'risk_multiplier' => '1'];
        if (! self::enabled($p) || ($profile['market']['filter'] ?? null) === 'on') {
            return $base;
        }
        $blocked = ['blocked' => true, 'risk_multiplier' => '1'];
        if (($profile['market']['filter'] ?? null) !== 'off' || ($profile['status'] ?? null) !== 'complete' ||
            ($profile['market']['symbol'] ?? null) !== 'SPY' || ($profile['setup'] ?? null) !== 'pullback' ||
            ($profile['earnings']['status'] ?? null) !== 'pass' || array_diff($profile['entry_blockers'] ?? [], ['market_filter_off']) !== []) {
            return $blocked;
        }
        foreach (['uptrend', 'relative_strength', 'volatility', 'near_ema', 'above_fast_sma'] as $check) {
            if (($profile['checks'][$check] ?? null) !== true) {
                return $blocked;
            }
        }
        foreach ([$profile['indicators']['return'] ?? null, $profile['market']['return'] ?? null] as $return) {
            if (! is_string($return) || ! preg_match('/^-?\d+(?:\.\d+)?$/D', $return)) {
                return $blocked;
            }
        }
        if (Decimal::from($profile['indicators']['return'])->minus(Decimal::from($profile['market']['return']))->compareTo(Decimal::from('0.10')) < 0) {
            return $blocked;
        }

        return ['blocked' => false, 'risk_multiplier' => '0.5'];
    }

    public static function sizingSettings(array $profile, array $p, array $settings): array
    {
        $admission = self::admission($profile, $p);
        if ($admission['risk_multiplier'] === '0.5') {
            $settings['risk_per_trade_pct'] = (string) Decimal::from($settings['risk_per_trade_pct'])
                ->multipliedBy(Decimal::from('0.5'))->rounded(18, RoundingMode::DOWN);
        }

        return $settings;
    }
}
