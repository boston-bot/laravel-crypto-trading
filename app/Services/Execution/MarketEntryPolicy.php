<?php

namespace App\Services\Execution;

use App\Services\PaperTrading\Experiments\RegimeRelativeStrength;
use App\Services\PaperTrading\SignalParameters;
use App\Support\Mcp\Decimal;
use Brick\Math\RoundingMode;

/** Explicit owner-selected live admission. Reuses the fixed paper hypothesis; no independent signal engine. */
final class MarketEntryPolicy
{
    public const STRICT = 'strict_spy_200';

    public const PILOT = 'strong_pullback_half_risk_v1';

    public const VERSION = 'live_market_entry_v1';

    public static function assess(?array $profile, array $earnings, array $policy): array
    {
        $mode = $policy['market_entry_mode'] ?? self::STRICT;
        $admission = ['blocked' => true, 'risk_multiplier' => '1'];
        if ($profile !== null && $earnings['status'] === 'pass' && in_array($mode, [self::STRICT, self::PILOT], true)) {
            $profile['earnings'] = $earnings;
            $profile['entry_blockers'] = array_values(array_diff($profile['entry_blockers'] ?? [], ['earnings_blackout', 'earnings_date_unknown']));
            $parameters = SignalParameters::current()['values'];
            $admission = RegimeRelativeStrength::admission($profile, $mode === self::PILOT ? $parameters + ['entry_variant' => RegimeRelativeStrength::ID] : $parameters);
        }

        return ['version' => self::VERSION, 'mode' => $mode] + $admission + [
            'base_risk_per_trade_pct' => $policy['risk_per_trade_pct'],
            'effective_risk_per_trade_pct' => (string) Decimal::from($policy['risk_per_trade_pct'])->multipliedBy(Decimal::from($admission['risk_multiplier']))->rounded(18, RoundingMode::DOWN),
        ];
    }
}
