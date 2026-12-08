<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\ExactJsonNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class PublicResearchHttp
{
    /** Fixed read-only routes; no credentials, redirects, automatic retries or user-supplied URLs. */
    public function get(string $resource, array $query = []): array
    {
        $ticker = null;
        if ($resource === 'kalshi_cpi_series_fee_changes') {
            if ($query !== []) {
                throw new RuntimeException('Unsupported fee series query.');
            }
            $query = ['series_ticker' => 'KXCPI', 'show_historical' => 'true'];
        }
        if ($resource === 'kalshi_cpi_event_fee_changes') {
            $event = $query['event_ticker'] ?? null;
            $cursor = $query['cursor'] ?? null;
            if (! is_string($event) || ! preg_match('/^KXCPI-\d{2}(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)$/D', $event)
                || array_diff(array_keys($query), ['event_ticker', 'cursor']) !== []
                || ($cursor !== null && (! is_string($cursor) || strlen($cursor) > 1024 || preg_match('/[\x00-\x20\x7f]/', $cursor)))) {
                throw new RuntimeException('Invalid fee event scope.');
            }
            $query = ['event_ticker' => $event, 'limit' => 100];
            if ($cursor !== null) {
                $query['cursor'] = $cursor;
            }
        }
        if (in_array($resource, ['kalshi_cpi_market', 'kalshi_cpi_event'], true)) {
            $ticker = $query['ticker'] ?? null;
            $pattern = $resource === 'kalshi_cpi_market'
                ? '/^KXCPI-\d{2}(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)-[A-Z0-9.\-]+$/D'
                : '/^KXCPI-\d{2}(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)$/D';
            if (array_keys($query) !== ['ticker'] || ! is_string($ticker) || strlen($ticker) > 200 || ! preg_match($pattern, $ticker)) {
                throw new RuntimeException('Invalid CPI detail scope.');
            }
            $query = $resource === 'kalshi_cpi_event' ? ['exclude_markets' => 'true'] : [];
        }
        $url = match ($resource) {
            'kalshi_cpi' => 'https://external-api.kalshi.com/trade-api/v2/markets',
            'kalshi_cpi_series' => 'https://external-api.kalshi.com/trade-api/v2/series/KXCPI',
            'kalshi_cpi_series_fee_changes' => 'https://external-api.kalshi.com/trade-api/v2/series/fee_changes',
            'kalshi_cpi_event_fee_changes' => 'https://external-api.kalshi.com/trade-api/v2/events/fee_changes',
            'kalshi_books' => 'https://external-api.kalshi.com/trade-api/v2/markets/orderbooks',
            'kalshi_cpi_market' => 'https://external-api.kalshi.com/trade-api/v2/markets/'.$ticker,
            'kalshi_cpi_event' => 'https://external-api.kalshi.com/trade-api/v2/events/'.$ticker,
            'bls_cpi' => 'https://api.bls.gov/publicAPI/v2/timeseries/data/CUSR0000SA0',
            default => throw new RuntimeException('Unsupported research resource.'),
        };
        if ($resource === 'kalshi_cpi_series' && $query !== []) {
            throw new RuntimeException('Unsupported series query.');
        }
        if ($resource === 'kalshi_books') {
            $tickers = $query['tickers'] ?? null;
            if (array_keys($query) !== ['tickers'] || ! is_array($tickers) || ! array_is_list($tickers)
                || count($tickers) < 1 || count($tickers) > 75 || count(array_unique($tickers, SORT_REGULAR)) !== count($tickers)) {
                throw new RuntimeException('Invalid book scope.');
            }
            foreach ($tickers as $ticker) {
                if (! is_string($ticker) || strlen($ticker) > 200
                    || ! preg_match('/^KXCPI-\d{2}(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)-[A-Z0-9.\-]+$/D', $ticker)) {
                    throw new RuntimeException('Invalid CPI book ticker.');
                }
            }
            // OpenAPI form/explode array: repeat tickers, never PHP tickers[0] query syntax.
            $query = implode('&', array_map(fn ($ticker) => 'tickers='.rawurlencode($ticker), $tickers));
        }
        try {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(15)
                ->withOptions(['allow_redirects' => false, 'cookies' => false])->get($url, $query);
        } catch (Throwable) {
            throw new RuntimeException('PROVIDER_UNAVAILABLE');
        }
        if (! $response->successful()) {
            // Do not sleep/retry 429 or auth failures. Operator can retry later; no scheduled loop exists.
            throw new RuntimeException(match ($response->status()) {
                401, 403 => 'PROVIDER_ACCESS_DENIED', 429 => 'PROVIDER_RATE_LIMITED', default => 'PROVIDER_UNAVAILABLE',
            });
        }
        $body = $response->body();
        if (strlen($body) > 2 * 1024 * 1024) {
            throw new RuntimeException('PROVIDER_RESPONSE_TOO_LARGE');
        }
        try {
            $payload = ExactJsonNumbers::decode($body);
        } catch (Throwable) {
            throw new RuntimeException('PROVIDER_MALFORMED');
        }

        return ['payload' => $payload, 'raw_hash' => hash('sha256', $body), 'retrieved_at' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.u\Z'), 'source_uri' => $url];
    }
}
