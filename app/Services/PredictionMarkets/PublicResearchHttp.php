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
        $url = match ($resource) {
            'kalshi_cpi' => 'https://external-api.kalshi.com/trade-api/v2/markets',
            'bls_cpi' => 'https://api.bls.gov/publicAPI/v2/timeseries/data/CUSR0000SA0',
            default => throw new RuntimeException('Unsupported research resource.'),
        };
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
