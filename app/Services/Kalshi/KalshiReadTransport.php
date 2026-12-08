<?php

declare(strict_types=1);

namespace App\Services\Kalshi;

use App\Support\Mcp\ExactJsonNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/** Fixed GET allowlist. There is no caller-selected method, host, path or filter surface. */
final class KalshiReadTransport
{
    public const PATHS = [
        'balance' => '/trade-api/v2/portfolio/balance',
        'positions' => '/trade-api/v2/portfolio/positions',
        'orders' => '/trade-api/v2/portfolio/orders',
        'fills' => '/trade-api/v2/portfolio/fills',
        'historical_cutoff' => '/trade-api/v2/historical/cutoff',
        'historical_fills' => '/trade-api/v2/historical/fills',
        'historical_orders' => '/trade-api/v2/historical/orders',
        'historical_positions' => '/trade-api/v2/historical/positions',
        'settled_positions' => '/trade-api/v2/portfolio/positions',
        'settlements' => '/trade-api/v2/portfolio/settlements',
    ];

    private static array $lastBalanceStarted = [];

    public function get(string $environment, #[SensitiveParameter] string $keyId, #[SensitiveParameter] string $pem,
        string $resource, string $cursor = ''): array
    {
        if (config('kalshi.account_reads_enabled') !== true) {
            throw new RuntimeException('KALSHI_ACCOUNT_READS_DISABLED');
        }
        $host = match ($environment) {
            'demo' => 'https://external-api.demo.kalshi.co',
            'production' => 'https://external-api.kalshi.com',
            default => throw new RuntimeException('EXPLICIT_KALSHI_ENVIRONMENT_REQUIRED'),
        };
        if (! isset(self::PATHS[$resource]) || strlen($cursor) > 2048 || preg_match('/[\x00-\x1f\x7f]/', $cursor)
            || (in_array($resource, ['balance', 'historical_cutoff'], true) && $cursor !== '')) {
            throw new RuntimeException('UNREVIEWED_KALSHI_READ');
        }
        if ((str_starts_with($resource, 'historical_') || $resource === 'settled_positions') && config('kalshi.history_reads_enabled') !== true) {
            throw new RuntimeException('KALSHI_HISTORY_READS_DISABLED');
        }
        $path = self::PATHS[$resource];
        $headers = app(KalshiSigner::class)->headers($keyId, $pem, CarbonImmutable::now('UTC')->format('Uv'), $path);
        $query = ['subaccount' => '0'];
        if (! str_starts_with($resource, 'historical_') && ! in_array($resource, ['settlements', 'settled_positions'], true)) {
            $query['exchange_index'] = '0';
        }
        if (! in_array($resource, ['balance', 'historical_cutoff'], true)) {
            $query['limit'] = '100';
            if ($cursor !== '') {
                $query['cursor'] = $cursor;
            }
        }
        if ($resource === 'positions') {
            $query['settlement_status'] = 'unsettled';
        }
        if ($resource === 'settled_positions') {
            $query['settlement_status'] = 'settled';
        }
        if ($resource === 'historical_cutoff') {
            $query = [];
        }
        if ($resource === 'balance') {
            // Basic balance reads have a separate one-request-per-second bucket and no burst.
            // This process-local pacing does not claim control over other clients; a 429 still fails closed.
            $bucket = hash('sha256', $environment.':'.$keyId);
            $previous = self::$lastBalanceStarted[$bucket] ?? null;
            $wait = $previous === null ? 0 : 1_100_000_000 - (hrtime(true) - $previous);
            if ($wait > 0) {
                Sleep::for((int) ceil($wait / 1000))->microseconds();
            }
            self::$lastBalanceStarted[$bucket] = hrtime(true);
        }
        try {
            $response = Http::acceptJson()->withHeaders($headers)->connectTimeout(5)->timeout(10)
                ->withOptions(['allow_redirects' => false, 'cookies' => false, 'progress' => function ($total, $downloaded): void {
                    if ($downloaded > 1024 * 1024) {
                        throw new RuntimeException('OVERSIZED_KALSHI_RESPONSE');
                    }
                }])->get($host.$path, $query);
        } catch (Throwable) {
            throw new RuntimeException('KALSHI_ACCOUNT_READ_UNAVAILABLE');
        }
        if (! $response->successful()) {
            throw new RuntimeException(match ($response->status()) {
                401, 403 => 'KALSHI_ACCESS_DENIED', 429 => 'KALSHI_RATE_LIMITED', default => 'KALSHI_ACCOUNT_READ_UNAVAILABLE',
            });
        }
        if (strlen($response->body()) > 1024 * 1024) {
            throw new RuntimeException('OVERSIZED_KALSHI_RESPONSE');
        }
        try {
            $body = ExactJsonNumbers::decode($response->body());
            if (! is_array($body) || array_is_list($body)) {
                throw new RuntimeException('Invalid response object.');
            }
        } catch (Throwable) {
            throw new RuntimeException('KALSHI_BALANCE_CONTRACT_UNREVIEWED');
        }

        return ['body' => $body, 'source_hash' => hash('sha256', $response->body()),
            'retrieved_at' => CarbonImmutable::now('UTC')->toISOString()];
    }
}
