<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use Brick\Math\RoundingMode;
use RuntimeException;

/** REST depth evidence, not a timestamped executable book or a simulated fill. */
final class KalshiResearchBook
{
    public function normalize(array $book, string $tick): array
    {
        $bids = [];
        foreach (['yes', 'no'] as $side) {
            $levels = $book[$side.'_dollars'] ?? null;
            if (! is_array($levels) || ! array_is_list($levels) || count($levels) > 100) {
                throw new RuntimeException('Unsupported depth response.');
            }
            $previous = Decimal::from('0');
            $bids[$side] = [];
            foreach ($levels as $level) {
                if (! is_array($level) || ! array_is_list($level) || count($level) !== 2
                    || ! is_string($level[0]) || ! preg_match('/^\d{1,2}(?:\.\d{1,4})?$/D', $level[0])
                    || ! is_string($level[1]) || ! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $level[1])) {
                    throw new RuntimeException('Invalid fixed-point level.');
                }
                $price = Decimal::from($level[0]);
                $quantity = Decimal::from($level[1]);
                if ($price->compareTo($previous) <= 0 || $price->compareTo(Decimal::from('1')) >= 0
                    || $quantity->compareTo(Decimal::from('0')) <= 0) {
                    throw new RuntimeException('Invalid depth ordering or range.');
                }
                $price->dividedBy(Decimal::from($tick), 0, RoundingMode::UNNECESSARY);
                $bids[$side][] = ['price' => (string) $price->rounded(4, RoundingMode::UNNECESSARY),
                    'quantity' => (string) $quantity->rounded(2, RoundingMode::UNNECESSARY)];
                $previous = $price;
            }
        }
        $depth = [];
        foreach (['yes' => 'no', 'no' => 'yes'] as $side => $opposite) {
            $depth[$side] = ['bids' => array_reverse($bids[$side]),
                'asks' => array_map(fn ($level) => [
                    'price' => (string) Decimal::from('1')->minus(Decimal::from($level['price']))->rounded(4, RoundingMode::UNNECESSARY),
                    'quantity' => $level['quantity'],
                ], array_reverse($bids[$opposite]))];
            if ($depth[$side]['bids'] !== [] && $depth[$side]['asks'] !== []
                && Decimal::from($depth[$side]['bids'][0]['price'])->compareTo(Decimal::from($depth[$side]['asks'][0]['price'])) >= 0) {
                throw new RuntimeException('Crossed or locked binary book.');
            }
        }

        return ['depth' => $depth, 'source_at' => null, 'source_time_status' => 'not_provided_by_rest',
            'asks_derived_from' => 'opposite_outcome_bids', 'level_limit' => 100,
            // REST empty arrays can also mean an unknown ticker. Never infer tradability/existence.
            'empty_or_missing_side' => $bids['yes'] === [] || $bids['no'] === [],
            'complete_exchange_book' => false, 'eligible_for_paper' => false];
    }
}
