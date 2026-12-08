<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** Descriptive empirical monthly-change baseline, never a calibrated trading probability. */
final class CpiBaseline
{
    public const VERSION = 'cpi_current_vintage_frequency_v1';

    public const INITIAL_RELEASE_VERSION = 'cpi_initial_release_frequency_v1';

    /** Validated release-vintage rows only; revised values never become initial releases. */
    public function initialReleases(array $rules, array $releases, CarbonImmutable $asOf): array
    {
        $base = ['model_version' => self::INITIAL_RELEASE_VERSION, 'status' => 'abstain', 'p_yes' => null,
            'interval_low' => null, 'interval_high' => null, 'sample_size' => 0, 'effective_sample_size' => null,
            'training_cutoff' => null, 'calibration' => 'none', 'evidence_ids' => []];
        $minimum = CarbonImmutable::parse($rules['period'].'-01')->subMonths(24)->format('Y-m');
        $previous = CarbonImmutable::parse($rules['period'].'-01')->subMonth()->format('Y-m');
        $samples = [];
        $ids = [];
        foreach ($releases as $release) {
            if ($release['vintage'] === 'initial' && $release['period'] < $rules['period'] && $release['period'] >= $minimum
                && $release['value'] !== null && CarbonImmutable::parse($release['available_at'])->lessThanOrEqualTo($asOf)) {
                $samples[$release['period']] = $release['value'];
                $ids[$release['period']] = $release['id'];
            }
        }
        ksort($samples);
        ksort($ids);
        $base = array_replace($base, ['sample_size' => count($samples), 'evidence_ids' => array_values($ids),
            'training_cutoff' => $samples === [] ? null : array_key_last($samples)]);
        if (! isset($samples[$previous])) {
            return $base + ['reasons' => ['LATEST_INITIAL_RELEASE_UNAVAILABLE_AS_OF']];
        }
        if (count($samples) < 12) {
            return $base + ['reasons' => ['INSUFFICIENT_SAMPLE']];
        }

        return array_replace($base, ['status' => 'descriptive_baseline', 'p_yes' => $this->frequency($samples, $rules['threshold']),
            'interval_low' => '0', 'interval_high' => '1', 'samples' => $samples,
            'reasons' => ['UNCALIBRATED_EMPIRICAL_BASELINE', 'SERIAL_DEPENDENCE_UNKNOWN']]);
    }

    public function forecast(array $rules, array $evidence, CarbonImmutable $asOf): array
    {
        $base = ['model_version' => self::VERSION, 'p_yes' => null, 'interval_low' => null, 'interval_high' => null,
            'sample_size' => 0, 'effective_sample_size' => null, 'training_cutoff' => null,
            'calibration' => 'none', 'status' => 'abstain'];
        if (($evidence['series'] ?? null) !== CpiEvidence::SERIES || ($evidence['vintage'] ?? null) !== 'current_at_retrieval'
            || CarbonImmutable::parse($evidence['available_at'])->greaterThan($asOf)) {
            return $base + ['reasons' => ['EVIDENCE_UNAVAILABLE_AS_OF']];
        }
        if (($rules['unit'] ?? null) !== 'percent' || ($rules['metric'] ?? null) !== 'cpi_monthly_sa_percent' || ($rules['operator'] ?? null) !== '>'
            || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $rules['period'] ?? '')) {
            return $base + ['reasons' => ['UNSUPPORTED_MODEL_RULES']];
        }
        $values = $evidence['values'];
        if ($values === [] || array_key_last($values) !== CarbonImmutable::parse($rules['period'].'-01')->subMonth()->format('Y-m')) {
            return $base + ['reasons' => ['EVIDENCE_STALE_OR_TARGET_LEAKAGE']];
        }
        $samples = [];
        foreach ($values as $period => $value) {
            $previous = CarbonImmutable::parse($period.'-01')->subMonth()->format('Y-m');
            if (! isset($values[$previous])) {
                continue;
            }
            $change = Decimal::from($value)->minus(Decimal::from($values[$previous]))
                ->multipliedBy(Decimal::from('100'))->dividedBy(Decimal::from($values[$previous]), 18)
                ->rounded(1, RoundingMode::HALF_UP);
            $samples[$period] = (string) $change;
        }
        // Freeze a simple trailing 24-month window; gaps remain gaps, never filled.
        $minimum = CarbonImmutable::parse($rules['period'].'-01')->subMonths(24)->format('Y-m');
        $samples = array_filter($samples, fn ($period) => $period >= $minimum, ARRAY_FILTER_USE_KEY);
        if (count($samples) < 12) {
            return array_replace($base, ['sample_size' => count($samples), 'reasons' => ['INSUFFICIENT_SAMPLE']]);
        }
        $p = $this->frequency($samples, $rules['threshold']);

        return array_replace($base, ['status' => 'descriptive_baseline', 'p_yes' => (string) $p,
            // No independence/calibration evidence: use the full conservative range, not a false confidence interval.
            'interval_low' => '0', 'interval_high' => '1', 'sample_size' => count($samples),
            'training_cutoff' => array_key_last($samples), 'samples' => $samples,
            'rounding_assumption' => 'monthly_change_half_up_one_decimal_unverified_for_contract',
            'reasons' => ['UNCALIBRATED_EMPIRICAL_BASELINE', 'CURRENT_VINTAGE_NOT_INITIAL_RELEASE', 'SERIAL_DEPENDENCE_UNKNOWN']]);
    }

    private function frequency(array $samples, string $threshold): string
    {
        $wins = count(array_filter($samples, fn ($value) => Decimal::from($value)->compareTo(Decimal::from($threshold)) > 0));

        return (string) Decimal::from((string) ($wins + 1))->dividedBy(Decimal::from((string) (count($samples) + 2)), 18);
    }
}
