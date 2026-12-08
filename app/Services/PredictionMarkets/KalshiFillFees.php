<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use Brick\Math\RoundingMode;
use RuntimeException;

/** Exact hypothetical single-order fill accounting. Does not determine venue fee applicability. */
final class KalshiFillFees
{
    public const ROUNDING_VERSION = 'kalshi_fill_rounding_2026_12_06_v1';

    public function evaluate(array $schedule, array $fills, string $balancePrecision): array
    {
        $this->validateInputs($fills, $balancePrecision);
        foreach (['model_version', 'rounding_version'] as $key) {
            if (! is_string($schedule[$key] ?? null) || ! preg_match('/^[a-z0-9_]{1,100}$/D', $schedule[$key])) {
                throw new RuntimeException('Versioned fee assumptions required.');
            }
        }
        if ($schedule['rounding_version'] !== self::ROUNDING_VERSION) {
            throw new RuntimeException('Unsupported fill rounding version.');
        }
        $rates = [];
        foreach (['taker_coefficient', 'maker_coefficient', 'multiplier'] as $key) {
            $rates[$key] = self::amount($schedule[$key] ?? null, 8);
            if ($rates[$key]->compareTo(Decimal::from($key === 'multiplier' ? '10000' : '1')) > 0) {
                throw new RuntimeException('Unsupported fee rate.');
            }
        }
        $scale = $balancePrecision === '0.0001' ? 4 : 2;
        $zero = Decimal::from('0');
        $carry = $zero;
        $totalFee = $zero;
        $totalChange = $zero;
        $rows = [];
        foreach ($fills as $fill) {
            $price = self::amount($fill['price'], 4);
            $quantity = self::amount($fill['quantity'], 2);
            $notional = $price->multipliedBy($quantity);
            $revenue = $fill['action'] === 'buy' ? $zero->minus($notional) : $notional;
            $modelFee = $rates[$fill['liquidity'].'_coefficient']->multipliedBy($rates['multiplier'])
                ->multipliedBy($quantity)->multipliedBy($price)->multipliedBy(Decimal::from('1')->minus($price));
            $tradeFee = $modelFee->rounded(6, RoundingMode::CEILING);
            $unaligned = $revenue->minus($tradeFee);
            // FLOOR is essential for negative buy cash flows; truncation would undercharge.
            $aligned = $unaligned->rounded($scale, RoundingMode::FLOOR);
            $roundingFee = $unaligned->minus($aligned);
            $carry = $carry->plus($roundingFee);
            $rebate = $carry->rounded($scale, RoundingMode::FLOOR);
            $feeBeforeRebate = $tradeFee->plus($roundingFee);
            $cap = $feeBeforeRebate->rounded($scale, RoundingMode::FLOOR);
            if ($rebate->compareTo($cap) > 0) {
                $rebate = $cap;
            }
            $carry = $carry->minus($rebate);
            $netFee = $feeBeforeRebate->minus($rebate);
            $change = $aligned->plus($rebate);
            $totalFee = $totalFee->plus($netFee);
            $totalChange = $totalChange->plus($change);
            $rows[] = ['id' => $fill['id'], 'action' => $fill['action'], 'liquidity' => $fill['liquidity'],
                'price' => (string) $price, 'quantity' => (string) $quantity,
                'signed_revenue' => self::money($revenue), 'unrounded_model_fee' => (string) $modelFee,
                'trade_fee' => self::money($tradeFee), 'rounding_fee' => self::money($roundingFee),
                'rebate' => self::money($rebate), 'net_fee' => self::money($netFee),
                'balance_change' => self::money($change), 'rounding_carry' => self::money($carry)];
        }

        return ['schedule' => $schedule, 'balance_precision_assumption' => $balancePrecision,
            'fills' => $rows, 'total_net_fee' => self::money($totalFee), 'total_balance_change' => self::money($totalChange),
            'rounding_carry' => self::money($carry), 'label' => 'hypothetical_fill_costs_not_a_fill_or_account_entitlement',
            'eligible_for_paper' => false, 'execution_authorized' => false];
    }

    public function validateInputs(array $fills, string $balancePrecision): void
    {
        if (! in_array($balancePrecision, ['0.0001', '0.01'], true) || ! array_is_list($fills) || $fills === [] || count($fills) > 100) {
            throw new RuntimeException('Explicit balance precision and bounded fills required.');
        }
        $zero = Decimal::from('0');
        $ids = [];
        $action = null;
        foreach ($fills as $fill) {
            if (! is_array($fill) || ! is_string($fill['id'] ?? null) || ! preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $fill['id'])
                || array_diff(array_keys($fill), ['id', 'action', 'liquidity', 'price', 'quantity']) !== []
                || isset($ids[$fill['id']]) || ! in_array($fill['action'] ?? null, ['buy', 'sell'], true)
                || ! in_array($fill['liquidity'] ?? null, ['maker', 'taker'], true)) {
                throw new RuntimeException('Malformed or duplicate hypothetical fill.');
            }
            $ids[$fill['id']] = true;
            $action ??= $fill['action'];
            if ($action !== $fill['action']) {
                throw new RuntimeException('An order cannot mix buy and sell fills.');
            }
            $price = self::amount($fill['price'] ?? null, 4);
            $quantity = self::amount($fill['quantity'] ?? null, 2);
            if ($price->compareTo($zero) <= 0 || $price->compareTo(Decimal::from('1')) >= 0 || $quantity->compareTo($zero) <= 0) {
                throw new RuntimeException('Invalid binary price or fill quantity.');
            }
        }
    }

    private static function amount(mixed $value, int $scale): Decimal
    {
        if (! is_string($value) || ! preg_match('/^\d{1,12}(?:\.\d{1,'.$scale.'})?$/D', $value)) {
            throw new RuntimeException('Expected bounded quoted fee decimal.');
        }

        return Decimal::from($value);
    }

    private static function money(Decimal $value): string
    {
        return (string) $value->rounded(6, RoundingMode::UNNECESSARY);
    }
}
