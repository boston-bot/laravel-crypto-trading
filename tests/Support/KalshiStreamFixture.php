<?php

namespace Tests\Support;

use App\Services\Kalshi\KalshiStreamClient;
use Carbon\CarbonImmutable;
use Closure;
use RuntimeException;

/** Fake connection boundary. Never opens a socket or uses a real credential. */
final class KalshiStreamFixture implements KalshiStreamClient
{
    public int $calls = 0;

    public ?Closure $duringCapture = null;

    public bool $fail = false;

    public array $lastHeaders = [];

    public function __construct(public ?array $messages = null) {}

    public function capture(string $environment, #[\SensitiveParameter] array $headers, array $tickers, Closure $consumer): void
    {
        $this->calls++;
        $this->lastHeaders = $headers;
        ($this->duringCapture ?? static fn () => null)();
        foreach ($this->messages ?? [self::ack(), self::snapshot()] as $message) {
            if ($consumer(json_encode($message, JSON_THROW_ON_ERROR), CarbonImmutable::now('UTC')) === true) {
                if ($this->fail) {
                    throw new RuntimeException('SECRET upstream failure');
                }

                return;
            }
        }
        throw new RuntimeException('SECRET incomplete socket or timeout');
    }

    public static function ack(): array
    {
        return ['id' => 1, 'type' => 'subscribed', 'msg' => ['channel' => 'orderbook_delta', 'sid' => 2]];
    }

    public static function snapshot(string $threshold = '0.2', int $seq = 2, int $clock = 100): array
    {
        return ['type' => 'orderbook_snapshot', 'sending_ts_ms' => CarbonImmutable::now()->subMillisecond()->format('Uv'),
            'sid' => 2, 'seq' => $seq, 'msg' => ['market_ticker' => 'KXCPI-26NOV-T'.$threshold,
                'market_id' => $threshold === '0.2' ? 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee' : 'aaaaaaaa-bbbb-4ccc-8ddd-ffffffffffff',
                'clock' => $clock, 'yes_dollars_fp' => [['0.5100', '2.50'], ['0.5300', '100.00']],
                'no_dollars_fp' => [['0.4300', '9.00'], ['0.4500', '3.75']]]];
    }

    public static function delta(int $seq = 3, int $clock = 101): array
    {
        return ['type' => 'orderbook_delta', 'sending_ts_ms' => CarbonImmutable::now()->subMillisecond()->format('Uv'), 'sid' => 2, 'seq' => $seq,
            'msg' => ['market_ticker' => 'KXCPI-26NOV-T0.2', 'market_id' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
                'clock' => $clock, 'side' => 'yes', 'price_dollars' => '0.5300', 'delta_fp' => '-0.25',
                'ts_ms' => CarbonImmutable::now()->subMilliseconds(2)->format('Uv'), 'ts' => CarbonImmutable::now()->subMilliseconds(2)->format('Y-m-d\TH:i:s\Z'),
                'client_order_id' => 'PRIVATE synthetic annotation']];
    }
}
