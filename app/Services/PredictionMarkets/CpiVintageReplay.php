<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use RuntimeException;

/** Forecast scoring only. No quotes, cash, orders, fees or settlement authority. */
final class CpiVintageReplay
{
    public const VERSION = 'cpi_fixture_vintage_replay_v3';

    public function run(array $dataset, string $phase, ?array $calibration = null): array
    {
        if (! in_array($phase, ['development', 'holdout'], true)) {
            throw new RuntimeException('Unsupported replay phase.');
        }
        $dataset = (new CpiVintageDataset)->validate($dataset);
        $firstValidation = array_values(array_filter($dataset['events'], fn ($event) => $event['split'] === 'validation'))[0];
        $fitAsOf = CpiVintageDataset::time($firstValidation['as_of'])->subSecond()->format('Y-m-d\TH:i:s\Z');
        $context = $this->calibrationContext($dataset, $fitAsOf);
        $events = [];
        foreach ($dataset['events'] as $event) {
            if (($phase === 'holdout') === ($event['split'] === 'holdout')) {
                $events[] = $this->forecast($dataset, $event);
            }
        }
        $calibrator = new HistogramCalibration;
        if ($phase === 'development') {
            if ($calibration !== null) {
                throw new RuntimeException('Development must fit its own calibration partition.');
            }
            $calibration = $calibrator->fit(array_values(array_filter($events, fn ($event) => $event['split'] === 'calibration')), $fitAsOf, $context);
        } elseif ($calibration === null) {
            throw new RuntimeException('Frozen development calibration required for holdout.');
        }
        $calibrator->verify($calibration, $fitAsOf, $context);
        foreach ($events as &$event) {
            $event['calibrated_forecast'] = $calibrator->apply($calibration, $event);
        }
        unset($event);
        $metrics = $comparisons = [];
        $scores = new ForecastScores;
        foreach (array_unique(array_column($events, 'split')) as $split) {
            $partition = array_values(array_filter($events, fn ($event) => $event['split'] === $split));
            $metrics[$split] = $scores->score($partition);
            if (in_array($split, ['validation', 'holdout'], true)) {
                $comparisons[$split] = $scores->compare($partition);
            }
        }

        return ['version' => self::VERSION, 'phase' => $phase, 'status' => 'completed', 'synthetic' => true,
            'scope' => 'forecast_scoring_only', 'model_version' => CpiBaseline::INITIAL_RELEASE_VERSION,
            'dataset_hash' => hash('sha256', json_encode($dataset, JSON_THROW_ON_ERROR)),
            'events' => $events, 'metrics_by_split' => $metrics, 'calibration' => $calibration,
            'calibration_evaluation' => $comparisons,
            'market_benchmark' => null, 'pnl' => null, 'calibration_accepted' => false,
            'eligible_for_paper' => false, 'execution_authorized' => false,
            'limitations' => ['SYNTHETIC_AVAILABILITY_AND_OUTCOMES', 'UNCALIBRATED_BASELINE', 'SERIAL_DEPENDENCE_UNKNOWN',
                'SYNTHETIC_CALIBRATOR_NOT_ACCEPTED', 'NO_EXECUTABLE_QUOTE_HISTORY', 'ACTUAL_FEES_UNVERIFIED',
                'GOVERNING_SETTLEMENT_TERMS_UNVERIFIED', 'NO_HISTORICAL_PNL_OR_TRADE_READINESS']];
    }

    /** Post-fit counterfactual inputs only. Target labels and the saved calibrator never change. */
    public function stress(array $dataset, array $calibration, string $scenario): array
    {
        $dataset = (new CpiVintageDataset)->validate($dataset);
        $assumptions = ReplayStressPlan::scenarios()[$scenario] ?? throw new RuntimeException('Unregistered stress scenario.');
        $firstValidation = array_values(array_filter($dataset['events'], fn ($event) => $event['split'] === 'validation'))[0];
        $fitAsOf = CpiVintageDataset::time($firstValidation['as_of'])->subSecond()->format('Y-m-d\TH:i:s\Z');
        $calibrator = new HistogramCalibration;
        $calibrator->verify($calibration, $fitAsOf, $this->calibrationContext($dataset, $fitAsOf));
        $assumptions['post_fit_after'] = $fitAsOf;
        $events = [];
        foreach ($dataset['events'] as $event) {
            if (in_array($event['split'], ['validation', 'holdout'], true)) {
                $row = $this->forecast($dataset, $event, $assumptions);
                $row['calibrated_forecast'] = $calibrator->apply($calibration, $row);
                $events[] = $row;
            }
        }

        return $events;
    }

    private function forecast(array $dataset, array $event, array $assumptions = []): array
    {
        $asOf = CpiVintageDataset::time($event['as_of']);
        $rules = ['period' => $event['period'], 'threshold' => $event['threshold']];
        $available = [];
        foreach ($dataset['releases'] as $release) {
            if ($release['period'] >= $event['period']) {
                continue;
            }
            $time = CpiVintageDataset::time($release['available_at']);
            if ($assumptions !== [] && $time->greaterThan(CpiVintageDataset::time($assumptions['post_fit_after']))) {
                if ($assumptions['drop_post_fit']) {
                    continue;
                }
                $time = $time->addDays($assumptions['feature_delay_days']);
                $release['available_at'] = $time->format('Y-m-d\TH:i:s\Z');
            }
            if ($time->lessThanOrEqualTo($asOf)) {
                $available[] = $release;
            }
        }
        $forecast = (new CpiBaseline)->initialReleases($rules, $available, $asOf);
        if ($assumptions !== []) {
            $forecast['counterfactual_assumptions'] = $assumptions;
            if ($forecast['p_yes'] !== null && $assumptions['probability_bias'] !== '0') {
                $p = Decimal::from($forecast['p_yes'])->plus(Decimal::from($assumptions['probability_bias']));
                $forecast['p_yes'] = $p->compareTo(Decimal::from('0')) < 0 ? '0'
                    : ($p->compareTo(Decimal::from('1')) > 0 ? '1' : (string) $p);
                $forecast['base_model_version'] = $forecast['model_version'];
                $forecast['model_version'] = 'cpi_probability_bias_stress_v1';
                $forecast['status'] = 'counterfactual_probability_stress';
            }
        }
        // Labels join only AFTER forecasting and retain their availability for chronological fitting.
        $label = $labelId = $labelAvailable = null;
        foreach ($dataset['releases'] as $release) {
            if ($release['vintage'] === 'initial' && $release['period'] === $event['period'] && $release['value'] !== null
                && CpiVintageDataset::time($release['available_at'])->lessThanOrEqualTo(CpiVintageDataset::time($dataset['score_as_of']))) {
                $label = Decimal::from($release['value'])->compareTo(Decimal::from($event['threshold'])) > 0 ? '1' : '0';
                $labelId = $release['id'];
                $labelAvailable = $release['available_at'];
            }
        }

        return ['event_id' => $event['event_id'], 'period' => $event['period'], 'split' => $event['split'], 'as_of' => $event['as_of'],
            'forecast' => $forecast, 'outcome' => $label, 'outcome_evidence_id' => $labelId, 'outcome_available_at' => $labelAvailable,
            'benchmark_probability' => '0.5', 'input_fingerprint' => hash('sha256', json_encode([$event, $forecast], JSON_THROW_ON_ERROR))];
    }

    /** Source scope for verifying a frozen fit, excluding unavailable releases and future event labels. */
    private function calibrationContext(array $dataset, string $fitAsOf): string
    {
        $events = array_values(array_filter($dataset['events'], fn ($event) => $event['split'] === 'calibration'));
        $lastPeriod = $events[array_key_last($events)]['period'];
        $releases = array_values(array_filter($dataset['releases'], fn ($release) => $release['vintage'] === 'initial'
            && $release['period'] <= $lastPeriod && CpiVintageDataset::time($release['available_at'])->lessThanOrEqualTo(CpiVintageDataset::time($fitAsOf))));

        return hash('sha256', json_encode([$events, $releases], JSON_THROW_ON_ERROR));
    }
}
