<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use RuntimeException;

final class CpiEvidence
{
    public const SERIES = 'CUSR0000SA0';

    /** Current-vintage index snapshot. Published/source release time is deliberately unknown. */
    public function normalize(array $body, CarbonImmutable $retrievedAt, bool $synthetic): array
    {
        $series = $body['Results']['series'] ?? null;
        if (($body['status'] ?? null) !== 'REQUEST_SUCCEEDED' || ! is_array($body['message'] ?? null)
            || $body['message'] !== [] || ! is_array($series) || count($series) !== 1
            || ($series[0]['seriesID'] ?? null) !== self::SERIES || ! is_array($series[0]['data'] ?? null)
            || ! array_is_list($series[0]['data']) || count($series[0]['data']) > 120) {
            throw new RuntimeException('Unreviewed CPI evidence response.');
        }
        $values = [];
        $missing = [];
        foreach ($series[0]['data'] as $row) {
            if (! is_array($row) || ! preg_match('/^\d{4}$/D', $row['year'] ?? '') || ! preg_match('/^M(0[1-9]|1[0-2])$/D', $row['period'] ?? '')) {
                // M13 annual averages are not monthly observations.
                if (is_array($row) && ($row['period'] ?? null) === 'M13') {
                    continue;
                }
                throw new RuntimeException('Malformed CPI reference period.');
            }
            $period = $row['year'].'-'.substr($row['period'], 1);
            if ($period >= $retrievedAt->format('Y-m') || array_key_exists($period, $values) || in_array($period, $missing, true)) {
                throw new RuntimeException('Duplicate or future CPI reference period.');
            }
            if (($row['value'] ?? null) === '-') {
                $missing[] = $period;

                continue;
            }
            if (! is_string($row['value'] ?? null) || ! preg_match('/^\d{1,6}(?:\.\d{1,6})?$/D', $row['value']) || Decimal::from($row['value'])->compareTo(Decimal::from('0')) <= 0) {
                throw new RuntimeException('Invalid CPI index.');
            }
            if (! is_array($row['footnotes'] ?? null)) {
                throw new RuntimeException('Missing CPI footnotes.');
            }
            // Footnotes can qualify values. Preserve them and abstain rather than silently using them.
            foreach ($row['footnotes'] as $note) {
                if (! is_array($note) || array_filter($note, fn ($v) => $v !== '' && $v !== null) !== []) {
                    $missing[] = $period;

                    continue 2;
                }
            }
            $values[$period] = $row['value'];
        }
        ksort($values);
        sort($missing);

        return ['series' => self::SERIES, 'vintage' => 'current_at_retrieval', 'published_at' => null,
            'available_at' => $retrievedAt->format('Y-m-d\TH:i:s.u\Z'), 'values' => $values,
            'missing_periods' => $missing, 'synthetic' => $synthetic,
            'parser_version' => 'bls_current_cpi_v1', 'source_payload' => $body];
    }
}
