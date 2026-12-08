<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class MarketSnapshot
{
    private function __construct(public array $payload, public string $hash, public CarbonImmutable $sourceAt, public CarbonImmutable $closeAt) {}

    public static function from(array $data, CarbonImmutable $retrievedAt): self
    {
        foreach (['canonical_key', 'external_id', 'category', 'correlation_group', 'title', 'status', 'currency'] as $key) {
            if (! is_string($data[$key] ?? null) || trim($data[$key]) === '' || strlen($data[$key]) > 255) {
                throw new InvalidArgumentException('Malformed prediction identity.');
            }
        }
        if (! in_array($data['category'], config('prediction_markets.categories'), true) || $data['currency'] !== 'USD') {
            throw new InvalidArgumentException('Unsupported prediction category or currency.');
        }
        if (self::decimal($data['payout'] ?? null)->compareTo(Decimal::from('1')) !== 0) {
            throw new InvalidArgumentException('Only binary USD one-dollar payouts are supported.');
        }
        $tick = self::decimal($data['tick_size'] ?? null);
        if ($tick->compareTo(Decimal::from('0')) <= 0 || $tick->compareTo(Decimal::from('1')) > 0) {
            throw new InvalidArgumentException('Invalid tick size.');
        }
        $source = self::time($data['source_at'] ?? null);
        $close = self::time($data['close_at'] ?? null);
        if ($source->greaterThan($retrievedAt)) {
            throw new InvalidArgumentException('Future source time.');
        }
        // Unknown status is retained as unavailable, never inferred to be open.
        $data['normalized_status'] = in_array($data['status'], ['discovered', 'open', 'halted', 'closed', 'pending_settlement', 'settled', 'void', 'unavailable'], true)
            ? $data['status'] : 'unavailable';
        $rules = $data['rules'] ?? null;
        if (! is_array($rules)) {
            throw new InvalidArgumentException('Missing contract rules.');
        }
        foreach (['version', 'text', 'source', 'metric', 'operator', 'threshold', 'unit', 'period', 'vintage', 'timezone', 'revision_policy', 'rounding', 'payout_rule', 'cancellation_rule'] as $key) {
            if (! is_string($rules[$key] ?? null) || trim($rules[$key]) === '') {
                throw new InvalidArgumentException('Incomplete contract rules.');
            }
        }
        new DateTimeZone($rules['timezone']);
        self::decimal($rules['threshold']);
        if (! in_array($rules['operator'], ['>', '>=', '<', '<=', '='], true)) {
            throw new InvalidArgumentException('Unsupported comparison rule.');
        }
        $quote = $data['quote'] ?? null;
        if (! is_array($quote)) {
            throw new InvalidArgumentException('Missing quote record.');
        }
        foreach (['yes', 'no'] as $side) {
            foreach (['bid', 'ask'] as $type) {
                $value = $quote[$side.'_'.$type] ?? null;
                if ($value !== null) {
                    $price = self::decimal($value);
                    if ($price->compareTo(Decimal::from('0')) < 0 || $price->compareTo(Decimal::from('1')) > 0) {
                        throw new InvalidArgumentException('Invalid binary price.');
                    }
                    // Require a whole number of provider ticks using exact arithmetic.
                    $price->dividedBy($tick, 0, RoundingMode::UNNECESSARY);
                }
            }
            if (isset($quote[$side.'_bid'], $quote[$side.'_ask']) && self::decimal($quote[$side.'_bid'])->compareTo(self::decimal($quote[$side.'_ask'])) > 0) {
                throw new InvalidArgumentException('Crossed side book.');
            }
        }
        // Hash the exact decoded source record separately from derived normalization.
        $raw = $data;
        unset($raw['normalized_status']);

        return new self($data, hash('sha256', json_encode($raw, JSON_THROW_ON_ERROR)), $source, $close);
    }

    public function reasons(CarbonImmutable $asOf, string $provider = 'synthetic_fixture_v1'): array
    {
        $reasons = ['ROBINHOOD_MAPPING_UNVERIFIED', 'RULES_UNVERIFIED', 'FEES_UNKNOWN', 'DEPTH_MISSING'];
        $reasons[] = $provider === 'synthetic_fixture_v1' ? 'SYNTHETIC_DATA' : 'EXTERNAL_VENUE_RESEARCH_ONLY';
        if ($provider !== 'synthetic_fixture_v1') {
            $reasons[] = 'QUOTE_SOURCE_TIME_UNKNOWN';
        }
        if ($this->payload['normalized_status'] !== 'open' || $this->closeAt->lessThanOrEqualTo($asOf)) {
            $reasons[] = 'MARKET_CLOSED_OR_UNAVAILABLE';
        }
        if ($this->sourceAt->greaterThan($asOf) || $this->sourceAt->addSeconds(config('prediction_markets.quote_max_age_seconds'))->lessThan($asOf)) {
            $reasons[] = 'QUOTE_STALE';
        }
        foreach (['yes_bid', 'yes_ask', 'no_bid', 'no_ask'] as $key) {
            if (! isset($this->payload['quote'][$key])) {
                $reasons[] = 'QUOTE_INCOMPLETE';
                break;
            }
        }

        return $reasons;
    }

    private static function decimal(mixed $value): Decimal
    {
        if (! is_string($value) || strlen($value) > 40 || ! preg_match('/^-?\d{1,18}(?:\.\d{1,18})?$/D', $value)) {
            throw new InvalidArgumentException('Expected bounded quoted decimal.');
        }

        return Decimal::from($value);
    }

    private static function time(mixed $value): CarbonImmutable
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException('Missing UTC source time.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));
        if (! $date || $date->format('Y-m-d\TH:i:s\Z') !== $value) {
            throw new InvalidArgumentException('Expected exact UTC timestamp.');
        }

        return CarbonImmutable::instance($date);
    }
}
