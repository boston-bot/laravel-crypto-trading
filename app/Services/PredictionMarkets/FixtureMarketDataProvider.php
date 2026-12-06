<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use InvalidArgumentException;

/** Fixed local synthetic records. No HTTP client, credentials or order methods. */
final class FixtureMarketDataProvider implements PredictionMarketDataProvider
{
    public function identity(): string
    {
        return 'synthetic_fixture_v1';
    }

    public function capabilities(): array
    {
        return ['synthetic' => true, 'discovery' => true, 'quotes' => true,
            'depth' => false, 'fees' => false, 'settlements' => false, 'historical' => false,
            'robinhood_mapping' => false];
    }

    public function discoverMarkets(?string $cursor = null): MarketPage
    {
        if ($cursor !== null) {
            throw new InvalidArgumentException('Unsupported fixture cursor.');
        }

        return new MarketPage(json_decode(file_get_contents(resource_path('fixtures/prediction-markets/markets.json')), true, 32, JSON_THROW_ON_ERROR), null);
    }
}
