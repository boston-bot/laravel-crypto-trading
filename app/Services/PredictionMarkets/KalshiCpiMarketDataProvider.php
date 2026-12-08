<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use Carbon\CarbonImmutable;
use RuntimeException;

/** Public CPI monthly series only. External-venue research; no Robinhood equivalence. */
final class KalshiCpiMarketDataProvider implements PredictionMarketDataProvider
{
    public function __construct(private PublicResearchHttp $http) {}

    public function identity(): string
    {
        return 'kalshi_public_cpi_v1';
    }

    public function capabilities(): array
    {
        return ['synthetic' => false, 'discovery' => true, 'quotes' => true, 'quote_source_time' => false,
            'depth' => false, 'fees' => false, 'settlements' => false, 'historical' => false, 'robinhood_mapping' => false];
    }

    public function discoverMarkets(?string $cursor = null): MarketPage
    {
        if ($cursor !== null && (strlen($cursor) > 1024 || ! preg_match('/^[A-Za-z0-9_=+\/-]+$/D', $cursor))) {
            throw new RuntimeException('Invalid provider cursor.');
        }
        $read = $this->http->get('kalshi_cpi', array_filter(['series_ticker' => 'KXCPI', 'status' => 'open', 'limit' => '50', 'cursor' => $cursor], fn ($v) => $v !== null));
        $body = $read['payload'];
        if (! is_array($body['markets'] ?? null) || ! array_is_list($body['markets']) || ! is_string($body['cursor'] ?? null)) {
            throw new RuntimeException('Unreviewed market response.');
        }
        $records = [];
        foreach ($body['markets'] as $market) {
            if (! is_array($market) || ($market['market_type'] ?? null) !== 'binary'
                || ! preg_match('/^KXCPI-(\d{2})(JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)$/D', $market['event_ticker'] ?? '', $match)
                || ! is_string($market['ticker'] ?? null) || ! str_starts_with($market['ticker'], $market['event_ticker'].'-')
                || ($market['strike_type'] ?? null) !== 'greater' || ! is_string($market['floor_strike'] ?? null)
                || ($market['price_level_structure'] ?? null) !== 'linear_cent'
                || count($market['price_ranges'] ?? []) !== 1
                || ($market['price_ranges'][0]['start'] ?? null) !== '0.0000'
                || ($market['price_ranges'][0]['end'] ?? null) !== '1.0000'
                || ($market['price_ranges'][0]['step'] ?? null) !== '0.0100') {
                throw new RuntimeException('Unsupported CPI contract structure.');
            }
            foreach (['title', 'rules_primary', 'rules_secondary', 'updated_time', 'close_time', 'status', 'notional_value_dollars'] as $field) {
                if (! is_string($market[$field] ?? null) || $market[$field] === '') {
                    throw new RuntimeException('Incomplete CPI market.');
                }
            }
            if (CarbonImmutable::parse($market['updated_time'])->gt(CarbonImmutable::parse($read['retrieved_at']))) {
                throw new RuntimeException('Future provider source time.');
            }
            $month = array_search($match[2], ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'], true) + 1;
            $quote = ['depth' => null];
            foreach (['yes_bid', 'yes_ask', 'no_bid', 'no_ask'] as $key) {
                $quote[$key] = $market[$key.'_dollars'] ?? null;
            }
            $records[] = [
                'canonical_key' => 'kalshi:'.$market['event_ticker'], 'external_id' => $market['ticker'],
                'category' => 'macroeconomic', 'correlation_group' => 'cpi-monthly:20'.$match[1].'-'.sprintf('%02d', $month),
                'title' => $market['title'], 'status' => match ($market['status']) {
                    'active' => 'open', 'initialized' => 'discovered', 'inactive' => 'halted', 'closed' => 'closed',
                    'determined' => 'pending_settlement', 'finalized' => 'settled', default => 'unavailable',
                },
                'currency' => 'USD', 'payout' => $market['notional_value_dollars'], 'tick_size' => '0.01',
                // updated_time is metadata provenance, not an authoritative book timestamp.
                'source_at' => $this->time($market['updated_time']), 'close_at' => $this->time($market['close_time']),
                'quote_source_at' => null, 'quote' => $quote, 'fees' => null,
                'rules' => [
                    'version' => hash('sha256', $market['rules_primary']."\n".$market['rules_secondary']),
                    'text' => $market['rules_primary']."\n".$market['rules_secondary'],
                    'source' => 'https://www.bls.gov/cpi/', 'metric' => 'cpi_monthly_sa_percent', 'operator' => '>',
                    'threshold' => $market['floor_strike'], 'unit' => 'percent', 'period' => '20'.$match[1].'-'.sprintf('%02d', $month),
                    'vintage' => 'unverified', 'timezone' => 'America/New_York', 'revision_policy' => 'unverified',
                    'rounding' => 'unverified', 'payout_rule' => 'unverified', 'cancellation_rule' => 'unverified',
                ],
                'provenance' => ['venue' => 'kalshi', 'raw_response_hash' => $read['raw_hash'], 'retrieved_at' => $read['retrieved_at'],
                    'source_uri' => $read['source_uri'], 'contract_family' => 'KXCPI', 'semantics_verified' => false,
                    'source_market' => $market],
            ];
        }

        return new MarketPage($records, $body['cursor'] === '' ? null : $body['cursor']);
    }

    private function time(string $value): string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z$/D', $value)) {
            throw new RuntimeException('Unsupported provider timestamp.');
        }

        $date = CarbonImmutable::parse($value)->utc();
        if ($date->format('Y-m-d\TH:i:s') !== substr($value, 0, 19)) {
            throw new RuntimeException('Invalid calendar timestamp.');
        }

        return $date->format('Y-m-d\TH:i:s\Z');
    }
}
