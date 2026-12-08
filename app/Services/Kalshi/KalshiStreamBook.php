<?php

declare(strict_types=1);

namespace App\Services\Kalshi;

use App\Services\PredictionMarkets\KalshiResearchBook;
use App\Support\Mcp\Decimal;
use App\Support\Mcp\ExactJsonNumbers;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;

/** One real-time subscription, one connection epoch. Never combines streams or invents quote time. */
final class KalshiStreamBook
{
    private ?string $sid = null;

    private ?int $sequence = null;

    private array $books = [];

    private array $frames = [];

    private int $bytes = 0;

    private ?CarbonImmutable $lastReceived = null;

    private bool $rejected = false;

    public function __construct(private array $ticks, private int $maxAgeSeconds = 60, private int $maxClockSkewMs = 250)
    {
        if ($ticks === [] || count($ticks) > 75 || $maxAgeSeconds < 1 || $maxAgeSeconds > 60 || $maxClockSkewMs < 0 || $maxClockSkewMs > 250) {
            throw new RuntimeException('Invalid stream bounds.');
        }
        foreach ($ticks as $ticker => $tick) {
            if (! is_string($ticker) || strlen($ticker) > 200
                || ! preg_match('/^KXCPI-\d{2}(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)-[A-Z0-9.\-]+$/D', $ticker)
                || ! is_string($tick) || ! preg_match('/^\d(?:\.\d{1,4})?$/D', $tick)
                || Decimal::from($tick)->compareTo(Decimal::from('0')) <= 0 || Decimal::from($tick)->compareTo(Decimal::from('1')) > 0) {
                throw new RuntimeException('Invalid stream market scope.');
            }
        }
    }

    public function accept(string $raw, CarbonImmutable $received): bool
    {
        if ($this->rejected) {
            throw new RuntimeException('Rejected stream requires a new capture.');
        }
        $this->rejected = true;
        $this->bytes += strlen($raw);
        if (strlen($raw) > 1024 * 1024 || $this->bytes > 4 * 1024 * 1024 || count($this->frames) >= 256
            || ($this->lastReceived !== null && $received->lt($this->lastReceived))) {
            throw new RuntimeException('Stream bounds or local time rejected.');
        }
        $message = ExactJsonNumbers::decode($raw);
        if (($message['type'] ?? null) === 'subscribed') {
            if ($this->sid !== null || ($message['id'] ?? null) !== '1'
                || ($message['msg']['channel'] ?? null) !== 'orderbook_delta') {
                throw new RuntimeException('Unexpected stream subscription.');
            }
            $this->sid = $this->integer($message['msg']['sid'] ?? null, 10);
        } else {
            if ($this->sid === null || ($message['sid'] ?? null) !== $this->sid
                || ! in_array($message['type'] ?? null, ['orderbook_snapshot', 'orderbook_delta'], true)) {
                throw new RuntimeException('Unexpected stream message.');
            }
            $sequence = (int) $this->integer($message['seq'] ?? null);
            if ($this->sequence !== null && $sequence !== $this->sequence + 1) {
                throw new RuntimeException('Stream sequence gap or duplicate.');
            }
            $this->sequence = $sequence;
            $sent = $this->milliseconds($message['sending_ts_ms'] ?? null);
            if ($sent->gt($received->addMilliseconds($this->maxClockSkewMs)) || $sent->addSeconds($this->maxAgeSeconds)->lt($received)) {
                throw new RuntimeException('Stream publication time unavailable or stale.');
            }
            $data = $message['msg'] ?? null;
            $ticker = $data['market_ticker'] ?? null;
            if (! is_array($data) || ! is_string($ticker) || ! array_key_exists($ticker, $this->ticks)
                || ! is_string($data['market_id'] ?? null) || ! Str::isUuid($data['market_id'])) {
                throw new RuntimeException('Unexpected stream market.');
            }
            $clock = $this->integer($data['clock'] ?? null);
            foreach ($this->books as $knownTicker => $known) {
                if ($knownTicker !== $ticker && $known['market_id'] === $data['market_id']) {
                    throw new RuntimeException('A stream market ID cannot identify two tickers.');
                }
            }
            $prior = $this->books[$ticker] ?? null;
            if ($prior !== null && ($prior['market_id'] !== $data['market_id'] || (int) $clock < (int) $prior['exchange_clock'])) {
                throw new RuntimeException('Stream market identity/clock changed; new capture required.');
            }
            if ($message['type'] === 'orderbook_snapshot') {
                $book = ['yes_dollars' => $data['yes_dollars_fp'] ?? null, 'no_dollars' => $data['no_dollars_fp'] ?? null];
                (new KalshiResearchBook)->normalize($book, $this->ticks[$ticker]);
                $levels = ['yes' => [], 'no' => []];
                foreach (['yes', 'no'] as $side) {
                    foreach ($book[$side.'_dollars'] as [$price, $quantity]) {
                        $levels[$side][$this->price($price, $ticker)] = (string) Decimal::from($quantity)->rounded(2, RoundingMode::UNNECESSARY);
                    }
                }
                $this->books[$ticker] = ['market_id' => $data['market_id'], 'levels' => $levels,
                    'snapshot_clock' => $clock, 'last_exchange_event_at' => null];
            } else {
                if ($prior === null || (int) $clock <= (int) $prior['snapshot_clock']
                    || ! in_array($data['side'] ?? null, ['yes', 'no'], true)
                    || ! is_string($data['delta_fp'] ?? null) || ! preg_match('/^-?\d{1,12}(?:\.\d{1,2})?$/D', $data['delta_fp'])) {
                    throw new RuntimeException('Invalid delta or delta before snapshot.');
                }
                $event = $this->milliseconds($data['ts_ms'] ?? null);
                if ($event->gt($sent)) {
                    throw new RuntimeException('Delta source time exceeds publication.');
                }
                if (isset($data['ts'])) {
                    if (! is_string($data['ts']) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z$/D', $data['ts'])
                        || CarbonImmutable::parse($data['ts'])->format('Y-m-d\TH:i:s') !== substr($data['ts'], 0, 19)
                        || CarbonImmutable::parse($data['ts'])->format('U') !== $event->format('U')) {
                        throw new RuntimeException('Delta source timestamps conflict.');
                    }
                }
                $price = $this->price($data['price_dollars'] ?? null, $ticker);
                $side = $data['side'];
                $quantity = Decimal::from($prior['levels'][$side][$price] ?? '0')->plus(Decimal::from($data['delta_fp']));
                if ($quantity->compareTo(Decimal::from('0')) < 0) {
                    throw new RuntimeException('Negative stream depth.');
                }
                if ($quantity->compareTo(Decimal::from('0')) === 0) {
                    unset($this->books[$ticker]['levels'][$side][$price]);
                } else {
                    $this->books[$ticker]['levels'][$side][$price] = (string) $quantity->rounded(2, RoundingMode::UNNECESSARY);
                }
                if (count($this->books[$ticker]['levels'][$side]) > 100) {
                    throw new RuntimeException('Stream depth bound exceeded.');
                }
                $this->books[$ticker]['last_exchange_event_at'] = $event->format('Y-m-d\TH:i:s.u\Z');
            }
            $this->books[$ticker] += ['ticker' => $ticker];
            $this->books[$ticker]['exchange_clock'] = $clock;
            $this->books[$ticker]['sequence'] = (string) $sequence;
            $this->books[$ticker]['server_sent_at'] = $sent->format('Y-m-d\TH:i:s.u\Z');
            $this->books[$ticker]['received_at'] = $received->utc()->format('Y-m-d\TH:i:s.u\Z');
            $this->books[$ticker]['server_sent_minus_receipt_ms'] = (int) $sent->format('Uv') - (int) $received->format('Uv');
            $this->books[$ticker]['server_time_status'] = $sent->gt($received) ? 'ahead_within_transport_allowance' : 'not_ahead';
        }
        $this->frames[] = ['raw' => $raw, 'sha256' => hash('sha256', $raw), 'received_at' => $received->utc()->format('Y-m-d\TH:i:s.u\Z')];
        $this->lastReceived = $received;
        $this->rejected = false;

        return count($this->books) === count($this->ticks);
    }

    public function result(): array
    {
        if ($this->rejected || count($this->books) !== count($this->ticks)) {
            throw new RuntimeException('Incomplete stream snapshot batch.');
        }
        $records = [];
        foreach ($this->ticks as $ticker => $tick) {
            $record = $this->books[$ticker];
            $book = [];
            foreach (['yes', 'no'] as $side) {
                $levels = $record['levels'][$side];
                uksort($levels, fn ($a, $b) => Decimal::from((string) $a)->compareTo(Decimal::from((string) $b)));
                $book[$side.'_dollars'] = array_map(fn ($p, $q) => [(string) $p, $q], array_keys($levels), array_values($levels));
            }
            $depth = (new KalshiResearchBook)->normalize($book, $tick);
            $depth['source_time_status'] = 'stream_quote_time_not_provided';
            unset($record['levels']);
            $records[] = $record + ['book' => $depth, 'sequence_contiguous' => true,
                'eligible_for_paper' => false, 'reasons' => ['QUOTE_SOURCE_TIME_UNKNOWN', 'SERVER_SEND_TIME_IS_NOT_QUOTE_TIME',
                    'RULES_AND_FEES_UNVERIFIED', 'VINTAGE_AND_CALIBRATION_UNVERIFIED']];
        }

        return ['subscription_id' => $this->sid, 'mode' => 'real_time_no_conflation', 'books' => $records,
            'clock_skew_allowance_ms' => $this->maxClockSkewMs,
            'frames' => $this->frames, 'message_count' => count($this->frames), 'bytes' => $this->bytes,
            'eligible_for_paper' => false, 'execution_authorized' => false];
    }

    private function integer(mixed $value, int $digits = 18): string
    {
        if (! is_string($value) || ! preg_match('/^[1-9]\d{0,'.($digits - 1).'}$/D', $value)) {
            throw new RuntimeException('Invalid stream integer.');
        }

        return $value;
    }

    private function milliseconds(mixed $value): CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^[1-9]\d{12}$/D', $value)) {
            throw new RuntimeException('Invalid stream timestamp.');
        }

        return CarbonImmutable::parse(gmdate('Y-m-d\TH:i:s', (int) substr($value, 0, 10)).'.'.substr($value, -3).'000Z');
    }

    private function price(mixed $value, string $ticker): string
    {
        if (! is_string($value) || ! preg_match('/^\d(?:\.\d{1,4})?$/D', $value)) {
            throw new RuntimeException('Invalid stream price.');
        }
        $price = Decimal::from($value);
        if ($price->compareTo(Decimal::from('0')) <= 0 || $price->compareTo(Decimal::from('1')) >= 0) {
            throw new RuntimeException('Invalid binary stream price.');
        }
        try {
            $price->dividedBy(Decimal::from($this->ticks[$ticker]), 0, RoundingMode::UNNECESSARY);
        } catch (\Throwable) {
            throw new RuntimeException('Stream price is off the contract tick grid.');
        }

        return (string) $price->rounded(4, RoundingMode::UNNECESSARY);
    }
}
