<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

interface PredictionMarketDataProvider
{
    public function identity(): string;

    /** Explicit capabilities; missing capabilities never imply zero-valued data. */
    public function capabilities(): array;

    public function discoverMarkets(?string $cursor = null): MarketPage;
}
