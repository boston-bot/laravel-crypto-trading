<?php

namespace Tests\Support;

/** Fabricated public response shapes. These are not live markets, fees or rules. */
final class KalshiMarketDataFixture
{
    public static function market(string $threshold = '0.2'): array
    {
        return ['ticker' => 'KXCPI-26NOV-T'.$threshold, 'event_ticker' => 'KXCPI-26NOV', 'market_type' => 'binary', 'exchange_index' => 0,
            'title' => 'SYNTHETIC market data test', 'strike_type' => 'greater', 'floor_strike' => $threshold,
            'rules_primary' => 'SYNTHETIC rules', 'rules_secondary' => 'Unverified fixture only.',
            'price_level_structure' => 'linear_cent', 'price_ranges' => [['end' => '1.0000', 'start' => '0.0000', 'step' => '0.0100']],
            'status' => 'active', 'notional_value_dollars' => '1.0000', 'updated_time' => '2026-12-06T17:59:00Z',
            'close_time' => '2026-12-10T13:29:00Z', 'yes_bid_dollars' => '0.53', 'yes_ask_dollars' => '0.55',
            'no_bid_dollars' => '0.45', 'no_ask_dollars' => '0.47'];
    }

    public static function book(string $threshold = '0.2'): array
    {
        return ['ticker' => 'KXCPI-26NOV-T'.$threshold,
            'orderbook_fp' => ['yes_dollars' => [['0.5100', '2.50'], ['0.5300', '100.00']],
                'no_dollars' => [['0.4300', '9.00'], ['0.4500', '3.75']]]];
    }

    public static function series(): array
    {
        return ['series' => ['ticker' => 'KXCPI', 'exchange_index' => 0, 'fee_type' => 'quadratic',
            'fee_multiplier' => '1.25000000', 'contract_url' => 'https://example.test/synthetic-contract',
            'contract_terms_url' => 'https://example.test/synthetic-terms',
            'settlement_sources' => [['name' => 'SYNTHETIC source', 'url' => 'https://example.test']]]];
    }

    public static function event(): array
    {
        return ['event' => ['event_ticker' => 'KXCPI-26NOV', 'series_ticker' => 'KXCPI', 'exchange_index' => 0,
            'fee_type_override' => null, 'fee_multiplier_override' => null]];
    }

    public static function fills(): array
    {
        return [['id' => 'hypothetical_1', 'action' => 'buy', 'liquidity' => 'taker', 'price' => '0.50', 'quantity' => '1.00']];
    }
}
