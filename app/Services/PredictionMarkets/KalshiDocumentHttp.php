<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Public source bytes only. Provider links cannot choose a destination or grant policy authority. */
final class KalshiDocumentHttp
{
    public const SOURCES = [
        'cpi_terms' => 'https://assets.kalshi.com/contract_terms/CPI.pdf',
        'fee_schedule' => 'https://kalshi.com/docs/kalshi-fee-schedule.pdf',
        'fee_rounding' => 'https://docs.kalshi.com/getting_started/fee_rounding.md',
    ];

    public function get(string $resource): array
    {
        $uri = self::SOURCES[$resource] ?? throw new RuntimeException('Unsupported document resource.');
        try {
            $response = Http::withHeaders(['Accept' => $resource === 'fee_rounding' ? 'text/markdown, text/plain' : 'application/pdf'])
                ->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false, 'cookies' => false,
                    'progress' => function ($total, $downloaded): void {
                        if ($downloaded > 2 * 1024 * 1024) {
                            throw new RuntimeException('Document size bound exceeded.');
                        }
                    }])->get($uri);
            $body = $response->body();
            if (! $response->successful() || $body === '' || strlen($body) > 2 * 1024 * 1024
                || ($resource !== 'fee_rounding' && ! str_starts_with($body, '%PDF-'))
                || ($resource === 'fee_rounding' && ! mb_check_encoding($body, 'UTF-8'))) {
                throw new RuntimeException('Document unavailable or unreviewed format.');
            }
        } catch (Throwable) {
            throw new RuntimeException('KALSHI_DOCUMENT_UNAVAILABLE');
        }

        return ['resource' => $resource, 'source_uri' => $uri, 'sha256' => hash('sha256', $body),
            'bytes' => strlen($body), 'body_base64' => base64_encode($body),
            'retrieved_at' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.u\Z')];
    }
}
