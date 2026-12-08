<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Services\PaperTrading\PaperFillPrice;
use App\Support\Mcp\Decimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use RuntimeException;

final class FixturePaperBook
{
    public static function validate(array $book, CarbonImmutable $at): array
    {
        if (($book['origin'] ?? null) !== 'synthetic_fixture' || ! is_string($book['scenario'] ?? null)) {
            throw new RuntimeException('Synthetic fixture book required.');
        }
        FixturePaperPolicy::scenario($book['scenario']);
        foreach (['source_at', 'retrieved_at'] as $key) {
            if (! is_string($book[$key] ?? null) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $book[$key])) {
                throw new RuntimeException('Exact UTC fixture timestamp required.');
            }
            $date = CarbonImmutable::parse($book[$key]);
            if ($date->format('Y-m-d\TH:i:s\Z') !== $book[$key] || $date->gt($at)) {
                throw new RuntimeException('Invalid or future fixture time.');
            }
        }
        if (CarbonImmutable::parse($book['source_at'])->gt(CarbonImmutable::parse($book['retrieved_at']))) {
            throw new RuntimeException('Future fixture source.');
        }
        foreach (['yes', 'no'] as $side) {
            foreach (['bids', 'asks'] as $kind) {
                $levels = $book[$side][$kind] ?? null;
                if (! is_array($levels) || ! array_is_list($levels) || count($levels) > 10) {
                    throw new RuntimeException('Missing or oversized fixture depth.');
                }
                $previous = null;
                foreach ($levels as $level) {
                    if (! is_array($level) || count($level) !== 2) {
                        throw new RuntimeException('Malformed fixture level.');
                    }
                    $price = FixturePaperPolicy::amount($level[0]);
                    $quantity = FixturePaperPolicy::amount($level[1]);
                    if ($price->compareTo(Decimal::from('0')) <= 0 || $price->compareTo(Decimal::from('1')) >= 0
                        || $quantity->compareTo(Decimal::from('0')) <= 0 || $quantity->compareTo(Decimal::from('10000')) > 0) {
                        throw new RuntimeException('Invalid fixture level.');
                    }
                    $price->rounded(2, RoundingMode::UNNECESSARY);
                    $quantity->rounded(0, RoundingMode::UNNECESSARY);
                    if ($previous !== null && ($kind === 'asks' ? $price->compareTo($previous) <= 0 : $price->compareTo($previous) >= 0)) {
                        throw new RuntimeException('Unsorted or duplicate fixture price.');
                    }
                    $previous = $price;
                }
            }
            if ($book[$side]['bids'] !== [] && $book[$side]['asks'] !== [] && Decimal::from($book[$side]['bids'][0][0])->compareTo(Decimal::from($book[$side]['asks'][0][0])) > 0) {
                throw new RuntimeException('Crossed fixture book.');
            }
        }

        return $book;
    }

    public static function price(string $intent, string $reference, array $policy): string
    {
        return (string) PaperFillPrice::calculate($intent === 'open' ? 'BUY' : 'SELL', $reference, $policy['slippage_bps'], 2);
    }
}
