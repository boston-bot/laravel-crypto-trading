<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

final readonly class MarketPage
{
    /** @param list<array> $markets Raw provider records, validated before persistence. */
    public function __construct(public array $markets, public ?string $nextCursor) {}
}
