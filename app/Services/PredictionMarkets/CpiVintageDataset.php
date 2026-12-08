<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use RuntimeException;

/** A bounded synthetic archive contract, not an importer or a claim of verified historical availability. */
final class CpiVintageDataset
{
    public const VERSION = 'synthetic_cpi_release_archive_v1';

    public function validate(array $data): array
    {
        if (($data['version'] ?? null) !== self::VERSION || ($data['synthetic'] ?? null) !== true
            || ($data['metric'] ?? null) !== 'cpi_monthly_sa_percent'
            || ! is_array($data['releases'] ?? null) || ! array_is_list($data['releases'])
            || count($data['releases']) < 1 || count($data['releases']) > 240
            || ! is_array($data['events'] ?? null) || ! array_is_list($data['events'])
            || count($data['events']) < 4 || count($data['events']) > 120) {
            throw new RuntimeException('Unsupported vintage dataset.');
        }
        $scoreAt = self::time($data['score_as_of'] ?? null);
        $ids = $identities = $initials = [];
        foreach ($data['releases'] as $row) {
            if (! is_array($row) || ! is_string($row['id'] ?? null) || ! preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $row['id'])
                || isset($ids[$row['id']]) || ! in_array($row['vintage'] ?? null, ['initial', 'revision'], true)
                || ($row['source_uri'] ?? null) !== 'synthetic://cpi-release-archive') {
                throw new RuntimeException('Invalid release identity/provenance.');
            }
            $period = self::period($row['period'] ?? null);
            $published = self::time($row['published_at'] ?? null);
            $available = self::time($row['available_at'] ?? null);
            if ($published->format('Y-m') <= $period || $available->lessThan($published) || $available->greaterThan($scoreAt)
                || ! array_key_exists('value', $row)) {
                throw new RuntimeException('Invalid release chronology.');
            }
            if ($row['value'] !== null) {
                self::value($row['value']);
            }
            $identity = $period.'|'.$row['vintage'].'|'.$row['published_at'];
            if (isset($identities[$identity]) || ($row['vintage'] === 'initial' && isset($initials[$period]))) {
                throw new RuntimeException('Ambiguous release vintage.');
            }
            $ids[$row['id']] = $identities[$identity] = true;
            if ($row['vintage'] === 'initial') {
                $initials[$period] = $row;
            }
        }
        foreach ($data['releases'] as $row) {
            if ($row['vintage'] === 'revision' && (! isset($initials[$row['period']])
                || self::time($row['published_at'])->lessThanOrEqualTo(self::time($initials[$row['period']]['published_at'])))) {
                throw new RuntimeException('Revision lacks an earlier initial release.');
            }
        }
        $eventIds = $periods = $splits = [];
        $previousTime = null;
        $previousSplit = -1;
        $previousPeriod = '';
        foreach ($data['events'] as $event) {
            if (! is_array($event) || ! is_string($event['event_id'] ?? null)
                || ! preg_match('/^fixture-cpi-\d{4}-\d{2}$/D', $event['event_id']) || isset($eventIds[$event['event_id']])) {
                throw new RuntimeException('Invalid replay event identity.');
            }
            $period = self::period($event['period'] ?? null);
            $asOf = self::time($event['as_of'] ?? null);
            $split = array_search($event['split'] ?? null, ['train', 'calibration', 'validation', 'holdout'], true);
            if ($event['event_id'] !== 'fixture-cpi-'.$period || isset($periods[$period]) || $period <= $previousPeriod
                || $split === false || $split < $previousSplit || ($previousTime && $asOf->lessThanOrEqualTo($previousTime))
                || ! isset($initials[$period]) || $asOf->greaterThanOrEqualTo(self::time($initials[$period]['published_at']))
                || $asOf->format('Y-m') < $period || $asOf->greaterThan($scoreAt)
                || ($event['operator'] ?? null) !== '>' || ($event['unit'] ?? null) !== 'percent') {
                throw new RuntimeException('Invalid chronological event split or target cutoff.');
            }
            self::value($event['threshold'] ?? null);
            $eventIds[$event['event_id']] = $periods[$period] = true;
            $splits[$split] = true;
            $previousSplit = $split;
            $previousTime = $asOf;
            $previousPeriod = $period;
        }
        if (count($splits) !== 4) {
            throw new RuntimeException('Four chronological event-grouped splits required.');
        }

        return $data;
    }

    public static function time(mixed $value): CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $value)) {
            throw new RuntimeException('Exact UTC timestamp required.');
        }
        $time = CarbonImmutable::parse($value);
        if ($time->format('Y-m-d\TH:i:s\Z') !== $value) {
            throw new RuntimeException('Invalid UTC timestamp.');
        }

        return $time;
    }

    private static function period(mixed $period): string
    {
        if (! is_string($period) || ! preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/D', $period)) {
            throw new RuntimeException('Invalid reference period.');
        }

        return $period;
    }

    private static function value(mixed $value): void
    {
        if (! is_string($value) || ! preg_match('/^-?\d{1,2}(?:\.\d{1,6})?$/D', $value)
            || Decimal::from($value)->compareTo(Decimal::from('-100')) <= 0) {
            throw new RuntimeException('Quoted monthly percent required.');
        }
    }
}
