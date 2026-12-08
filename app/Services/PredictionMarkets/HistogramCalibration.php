<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use RuntimeException;

/** Fixed-bin, Laplace-smoothed research calibrator. Never fits on validation or holdout outcomes. */
final class HistogramCalibration
{
    public const VERSION = 'synthetic_histogram_calibration_v1';

    public const MINIMUM_EVENTS = 12;

    public const MINIMUM_BIN_EVENTS = 5;

    public function fit(array $events, string $fitAsOf, string $sourceFingerprint): array
    {
        $cutoff = CpiVintageDataset::time($fitAsOf);
        $bins = array_fill(0, 5, ['count' => 0, 'wins' => 0, 'p_yes' => null]);
        $rows = $excluded = $seen = [];
        foreach ($events as $event) {
            if ($event['split'] !== 'calibration' || isset($seen[$event['event_id']])
                || CpiVintageDataset::time($event['as_of'])->greaterThanOrEqualTo($cutoff)) {
                throw new RuntimeException('Calibration partition/cutoff mismatch.');
            }
            $seen[$event['event_id']] = true;
            if ($event['forecast']['p_yes'] === null || $event['outcome'] === null || $event['outcome_available_at'] === null
                || CpiVintageDataset::time($event['outcome_available_at'])->greaterThan($cutoff)) {
                $excluded[] = $event['event_id'];

                continue;
            }
            if (CpiVintageDataset::time($event['outcome_available_at'])->lessThanOrEqualTo(CpiVintageDataset::time($event['as_of']))) {
                throw new RuntimeException('Calibration prediction does not precede its label.');
            }
            $index = ForecastScores::bin($event['forecast']['p_yes']);
            if (! in_array($event['outcome'], ['0', '1'], true)) {
                throw new RuntimeException('Invalid calibration outcome.');
            }
            $bins[$index]['count']++;
            $bins[$index]['wins'] += $event['outcome'] === '1' ? 1 : 0;
            $rows[] = ['event_id' => $event['event_id'], 'as_of' => $event['as_of'], 'p_yes' => $event['forecast']['p_yes'],
                'input_fingerprint' => $event['input_fingerprint'], 'outcome' => $event['outcome'],
                'outcome_evidence_id' => $event['outcome_evidence_id'], 'outcome_available_at' => $event['outcome_available_at']];
        }
        $fitted = count($rows) >= self::MINIMUM_EVENTS;
        foreach ($bins as &$bin) {
            if ($fitted && $bin['count'] >= self::MINIMUM_BIN_EVENTS) {
                $bin['p_yes'] = (string) Decimal::from((string) ($bin['wins'] + 1))->dividedBy(Decimal::from((string) ($bin['count'] + 2)), 18);
            }
        }
        unset($bin);
        $fitted = $fitted && array_filter($bins, fn ($bin) => $bin['p_yes'] !== null) !== [];
        $artifact = ['version' => self::VERSION, 'status' => $fitted ? 'fitted' : 'unavailable', 'fit_as_of' => $fitAsOf,
            'source_fingerprint' => $sourceFingerprint,
            'minimum_events' => self::MINIMUM_EVENTS, 'minimum_bin_events' => self::MINIMUM_BIN_EVENTS,
            'boundaries' => ['0', '0.2', '0.4', '0.6', '0.8', '1'], 'smoothing' => ['successes' => 1, 'trials' => 2],
            'sample_size' => count($rows), 'training_rows' => $rows, 'excluded_event_ids' => $excluded, 'bins' => $bins,
            'input_fingerprint' => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR)), 'synthetic' => true,
            'calibration_accepted' => false, 'independent_event_count' => null];
        $artifact['fingerprint'] = hash('sha256', json_encode($artifact, JSON_THROW_ON_ERROR));

        return $artifact;
    }

    public function verify(array $artifact, string $fitAsOf, string $sourceFingerprint): void
    {
        $fingerprint = $artifact['fingerprint'] ?? '';
        unset($artifact['fingerprint']);
        if (! is_string($fingerprint) || ! hash_equals($fingerprint, hash('sha256', json_encode($artifact, JSON_THROW_ON_ERROR)))
            || ($artifact['version'] ?? null) !== self::VERSION || ($artifact['fit_as_of'] ?? null) !== $fitAsOf
            || ($artifact['source_fingerprint'] ?? null) !== $sourceFingerprint
            || ($artifact['synthetic'] ?? null) !== true || ($artifact['calibration_accepted'] ?? null) !== false) {
            throw new RuntimeException('Frozen calibration integrity mismatch.');
        }
    }

    public function apply(array $artifact, array $event): array
    {
        $base = ['status' => 'abstain', 'p_yes' => null, 'artifact_hash' => $artifact['fingerprint']];
        if (! in_array($event['split'], ['validation', 'holdout'], true)) {
            return $base + ['reason' => 'CALIBRATION_FIT_PARTITION_NOT_OUT_OF_SAMPLE'];
        }
        if (CpiVintageDataset::time($event['as_of'])->lessThanOrEqualTo(CpiVintageDataset::time($artifact['fit_as_of']))) {
            throw new RuntimeException('Calibration artifact unavailable at decision.');
        }
        if ($artifact['status'] !== 'fitted') {
            return $base + ['reason' => 'CALIBRATION_SAMPLE_INSUFFICIENT'];
        }
        if ($event['forecast']['p_yes'] === null) {
            return $base + ['reason' => 'BASELINE_ABSTAINED'];
        }
        $p = $artifact['bins'][ForecastScores::bin($event['forecast']['p_yes'])]['p_yes'];
        if ($p === null) {
            return $base + ['reason' => 'CALIBRATION_BIN_UNSUPPORTED'];
        }
        DecimalLogLoss::probability($p);

        return array_replace($base, ['status' => 'synthetic_calibrated_forecast', 'p_yes' => $p, 'reason' => 'SYNTHETIC_CALIBRATION_NOT_ACCEPTED']);
    }
}
