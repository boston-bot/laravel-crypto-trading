<?php

declare(strict_types=1);

namespace App\Services\Kalshi;

use Amp\Http\Client\HttpClientBuilder;
use Amp\TimeoutCancellation;
use Amp\Websocket\Client\Rfc6455ConnectionFactory;
use Amp\Websocket\Client\Rfc6455Connector;
use Amp\Websocket\Client\WebsocketHandshake;
use Amp\Websocket\Parser\Rfc6455ParserFactory;
use Carbon\CarbonImmutable;
use Closure;
use RuntimeException;
use SensitiveParameter;
use Throwable;

final class AmpKalshiStreamClient implements KalshiStreamClient
{
    public function capture(string $environment, #[SensitiveParameter] array $headers, array $tickers, Closure $consumer): void
    {
        if (config('kalshi.account_reads_enabled') !== true || config('kalshi.market_stream_reads_enabled') !== true) {
            throw new RuntimeException('KALSHI_STREAM_DISABLED');
        }
        $uri = match ($environment) {
            'production' => 'wss://external-api-ws.kalshi.com/trade-api/ws/v2',
            'demo' => 'wss://external-api-ws.demo.kalshi.co/trade-api/ws/v2',
            default => throw new RuntimeException('EXPLICIT_KALSHI_ENVIRONMENT_REQUIRED'),
        };
        if ($tickers === [] || ! array_is_list($tickers) || count($tickers) > 75 || count(array_unique($tickers, SORT_REGULAR)) !== count($tickers)) {
            throw new RuntimeException('INVALID_KALSHI_STREAM_SCOPE');
        }
        foreach ($tickers as $ticker) {
            if (! is_string($ticker) || strlen($ticker) > 200 || ! preg_match('/^KXCPI-\d{2}(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)-[A-Z0-9.\-]+$/D', $ticker)) {
                throw new RuntimeException('INVALID_KALSHI_STREAM_SCOPE');
            }
        }
        // This guard also protects tests that instantiate the real adapter without the normal test binding.
        if (app()->environment('testing')) {
            throw new RuntimeException('UNEXPECTED_NATIVE_WEBSOCKET_IN_TEST');
        }
        $connection = null;
        try {
            $cancel = new TimeoutCancellation(25);
            $factory = new Rfc6455ConnectionFactory(
                parserFactory: new Rfc6455ParserFactory(messageSizeLimit: 1024 * 1024, frameSizeLimit: 1024 * 1024),
                closePeriod: 0.1,
            );
            // Disable the library's default retry/redirect behavior, including credential-bearing redirects.
            $http = (new HttpClientBuilder)->retry(0)->followRedirects(0)->build();
            $connector = new Rfc6455Connector($factory, $http, compressionContextFactory: null);
            $handshake = (new WebsocketHandshake($uri, $headers))->withTcpConnectTimeout(5)->withTlsHandshakeTimeout(5)->withHeaderSizeLimit(16384);
            $connection = $connector->connect($handshake, $cancel);
            $subscription = json_encode(['id' => 1, 'cmd' => 'subscribe',
                'params' => ['channels' => ['orderbook_delta'], 'market_tickers' => $tickers, 'update_interval_ms' => 0]], JSON_THROW_ON_ERROR);
            $sending = \Amp\async(fn () => $connection->sendText($subscription));
            $sending->ignore();
            $sending->await($cancel);
            $bytes = 0;
            for ($count = 0; $count < 256; $count++) {
                $message = $connection->receive($cancel);
                if ($message === null || ! $message->isText()) {
                    throw new RuntimeException('KALSHI_STREAM_INTERRUPTED');
                }
                $body = $message->buffer($cancel, 1024 * 1024);
                $bytes += strlen($body);
                if ($bytes > 4 * 1024 * 1024) {
                    throw new RuntimeException('KALSHI_STREAM_BOUND_EXCEEDED');
                }
                if ($consumer($body, CarbonImmutable::now('UTC')) === true) {
                    return;
                }
            }
            throw new RuntimeException('KALSHI_STREAM_BOUND_EXCEEDED');
        } catch (Throwable) {
            // Never expose handshake responses, headers, signatures or upstream exception messages.
            throw new RuntimeException('KALSHI_STREAM_UNAVAILABLE');
        } finally {
            if ($connection !== null) {
                try {
                    $connection->close();
                } catch (Throwable) {
                    // A close failure cannot turn an incomplete capture into a complete one.
                }
            }
        }
    }
}
