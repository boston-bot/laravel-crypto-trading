<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use InvalidArgumentException;

final class BinaryEconomics
{
    /** Hypothetical $1 binary economics; fee arguments are explicit per-contract assumptions, not a venue schedule. */
    public function evaluate(string $side, mixed $pYes, mixed $ask, mixed $entryFee, mixed $winFee = '0', mixed $lossFee = '0'): array
    {
        if (! in_array($side, ['yes', 'no'], true)) {
            throw new InvalidArgumentException('Invalid binary side.');
        }
        $one = Decimal::from('1');
        $zero = Decimal::from('0');
        $values = array_map(fn ($v) => Decimal::from($v), [$pYes, $ask, $entryFee, $winFee, $lossFee]);
        foreach ($values as $value) {
            if ($value->compareTo($zero) < 0 || $value->compareTo($one) > 0) {
                throw new InvalidArgumentException('Invalid probability, price or fee.');
            }
        }
        [$p, $price, $entry, $win, $loss] = $values;
        $p = $side === 'yes' ? $p : $one->minus($p);
        $cost = $price->plus($entry);
        if ($cost->compareTo($zero) <= 0) {
            throw new InvalidArgumentException('Nonpositive entry cost.');
        }
        $winNet = $one->minus($win);
        $ev = $p->multipliedBy($winNet)->minus($one->minus($p)->multipliedBy($loss))->minus($cost);
        if ($winNet->plus($loss)->compareTo($zero) <= 0) {
            throw new InvalidArgumentException('No positive net payout difference.');
        }
        $breakEven = $cost->plus($loss)->dividedBy($winNet->plus($loss), 18);

        return ['side_probability' => (string) $p, 'entry_cost' => (string) $cost, 'expected_net_profit' => (string) $ev,
            'expected_return_on_cost' => (string) $ev->dividedBy($cost, 18), 'break_even_probability' => (string) $breakEven,
            'max_loss' => (string) $cost->plus($loss), 'profit_if_win' => (string) $winNet->minus($cost)];
    }
}
