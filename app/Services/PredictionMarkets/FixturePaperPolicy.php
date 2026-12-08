<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use RuntimeException;

final class FixturePaperPolicy
{
    public const VERSION = 'prediction_fixture_paper_v1';

    public static function make(): array
    {
        $cash = self::amount(config('prediction_markets.paper_starting_cash'));
        if ($cash->compareTo(Decimal::from('1')) < 0 || $cash->compareTo(Decimal::from('100000')) > 0) {
            throw new RuntimeException('Invalid fixture starting cash.');
        }
        $policy = ['version' => self::VERSION, 'mode' => 'synthetic_fixture_only', 'currency' => 'USD',
            'starting_cash' => (string) $cash, 'event_loss_pct' => config('prediction_markets.paper_event_loss_pct'),
            'group_loss_pct' => config('prediction_markets.paper_group_loss_pct'), 'total_loss_pct' => config('prediction_markets.paper_total_loss_pct'),
            'drawdown_pct' => config('prediction_markets.paper_drawdown_pct'),
            'fee_version' => 'synthetic_flat_per_contract_v1', 'fee_per_contract' => '0.02',
            'slippage_bps' => '10', 'latency_seconds' => 1, 'quote_max_age_seconds' => 60,
            'order_lifetime_seconds' => 30, 'void_policy' => 'refund_notional_keep_entry_fees',
            'scenario_version' => 'synthetic_cpi_scenarios_v1'];
        foreach (['event_loss_pct' => '20', 'group_loss_pct' => '50', 'total_loss_pct' => '100', 'drawdown_pct' => '50'] as $key => $cap) {
            $value = self::amount($policy[$key]);
            if ($value->compareTo(Decimal::from('0')) <= 0 || $value->compareTo(Decimal::from($cap)) > 0) {
                throw new RuntimeException('Invalid fixture risk bound.');
            }
        }
        if (Decimal::from($policy['event_loss_pct'])->compareTo(Decimal::from($policy['group_loss_pct'])) > 0
            || Decimal::from($policy['group_loss_pct'])->compareTo(Decimal::from($policy['total_loss_pct'])) > 0) {
            throw new RuntimeException('Invalid fixture risk hierarchy.');
        }

        return $policy;
    }

    public static function amount(mixed $value): Decimal
    {
        if (! is_string($value) || ! preg_match('/^-?\d{1,12}(?:\.\d{1,8})?$/D', $value)) {
            throw new RuntimeException('Expected bounded quoted fixture decimal.');
        }

        return Decimal::from($value);
    }

    public static function scenario(string $key): array
    {
        // Fixed synthetic universe: these IDs cannot reference any public/provider market.
        if (! preg_match('/^synthetic_cpi_([1-9]|1[0-2])$/D', $key, $m)) {
            throw new RuntimeException('Only fixed synthetic scenarios are permitted.');
        }

        return ['key' => $key, 'group' => 'synthetic_cpi_group_'.intdiv((int) $m[1] - 1, 3),
            'p_yes_low' => '0.75', 'p_yes_high' => '0.85'];
    }
}
