<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** One fixed official archive route. No alternate hosts, redirects, credentials or retries. */
final class CpiReleaseHttp
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public static function date(string $date): CarbonImmutable
    {
        if (! preg_match('/^20\d{2}-\d{2}-\d{2}$/D', $date)) {
            throw new RuntimeException('Invalid release date.');
        }
        $parsed = CpiVintageDataset::time($date.'T00:00:00Z');
        if ($date < '2020-01-01' || $parsed->greaterThan(CarbonImmutable::now('UTC'))) {
            throw new RuntimeException('Unreviewed release date.');
        }

        return $parsed;
    }

    public static function uri(string $date): string
    {
        return 'https://www.bls.gov/news.release/archives/cpi_'.self::date($date)->format('mdY').'.htm';
    }

    public function get(string $date): array
    {
        $uri = self::uri($date);
        try {
            $response = Http::withHeaders(['Accept' => 'text/html'])->connectTimeout(5)->timeout(15)
                ->withOptions(['allow_redirects' => false, 'cookies' => false,
                    'progress' => function ($total, $downloaded): void {
                        if ($downloaded > self::MAX_BYTES) {
                            throw new RuntimeException('CPI_RELEASE_TOO_LARGE');
                        }
                    }])->get($uri);
        } catch (Throwable) {
            throw new RuntimeException('CPI_RELEASE_UNAVAILABLE');
        }
        if ($response->status() !== 200 || ($response->header('Content-Range') ?? '') !== '') {
            throw new RuntimeException(match ($response->status()) {
                401, 403 => 'CPI_RELEASE_ACCESS_DENIED', 429 => 'CPI_RELEASE_RATE_LIMITED',
                default => 'CPI_RELEASE_UNAVAILABLE',
            });
        }
        $body = $response->body();
        if ($body === '' || strlen($body) > self::MAX_BYTES || ! mb_check_encoding($body, 'UTF-8')
            || ! preg_match('/^text\/html(?:\s*;|$)/i', $response->header('Content-Type') ?? '')) {
            throw new RuntimeException('CPI_RELEASE_FORMAT_REJECTED');
        }

        return ['release_date' => $date, 'resource' => 'bls_cpi_'.str_replace('-', '', $date), 'source_uri' => $uri,
            'sha256' => hash('sha256', $body), 'bytes' => strlen($body), 'body_base64' => base64_encode($body),
            'retrieved_at' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.u\Z')];
    }
}
