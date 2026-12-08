<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use RuntimeException;

/** Frozen fixture robustness report; no fitting, selection, market economics or entry authority. */
final class ReplayRobustness
{
    public const VERSION = 'cpi_fixture_robustness_v1';

    public static function specification(): array
    {
        return ['version' => self::VERSION, 'uncertainty_version' => EventBlockUncertainty::VERSION,
            'seed' => EventBlockUncertainty::SEED, 'replicates' => EventBlockUncertainty::REPLICATES, 'block_months' => [1, 3],
            'minimum_groups' => EventBlockUncertainty::MINIMUM_GROUPS, 'minimum_blocks' => EventBlockUncertainty::MINIMUM_BLOCKS,
            'percentiles' => ['0.025', '0.975'], 'quantile_method' => 'nearest_rank', 'scenario_version' => ReplayStressPlan::VERSION,
            'scenarios' => ReplayStressPlan::scenarios(), 'unavailable_scenarios' => ReplayStressPlan::unavailable(),
            'labels' => 'unchanged_baseline_archive', 'calibration' => 'reuse_saved_artifact_without_refitting', 'model_selection' => false];
    }

    public function build(array $dataset, array $development, array $holdout): array
    {
        (new CpiVintageDataset)->validate($dataset);
        $datasetHash = hash('sha256', json_encode($dataset, JSON_THROW_ON_ERROR));
        foreach (['development' => $development, 'holdout' => $holdout] as $phase => $result) {
            if (($result['version'] ?? null) !== CpiVintageReplay::VERSION || ($result['phase'] ?? null) !== $phase
                || ($result['dataset_hash'] ?? null) !== $datasetHash || ($result['synthetic'] ?? null) !== true
                || ($result['eligible_for_paper'] ?? null) !== false || ($result['execution_authorized'] ?? null) !== false
                || ! is_array($result['calibration'] ?? null)) {
                throw new RuntimeException('Frozen robustness input mismatch.');
            }
            $expected = array_values(array_filter($dataset['events'], fn ($event) => ($phase === 'holdout') === ($event['split'] === 'holdout')));
            if (array_column($result['events'], 'event_id') !== array_column($expected, 'event_id')) {
                throw new RuntimeException('Robustness event coverage mismatch.');
            }
            foreach ($result['events'] as $i => $event) {
                if ($event['period'] !== $expected[$i]['period'] || $event['split'] !== $expected[$i]['split'] || $event['as_of'] !== $expected[$i]['as_of']
                    || $event['input_fingerprint'] !== hash('sha256', json_encode([$expected[$i], $event['forecast']], JSON_THROW_ON_ERROR))) {
                    throw new RuntimeException('Robustness event provenance mismatch.');
                }
            }
        }
        if ($development['calibration'] !== $holdout['calibration']) {
            throw new RuntimeException('Robustness calibration changed.');
        }
        $baseEvents = array_merge(array_values(array_filter($development['events'], fn ($event) => $event['split'] === 'validation')), $holdout['events']);
        $uncertainty = [];
        foreach (['validation', 'holdout'] as $partition) {
            $events = array_values(array_filter($baseEvents, fn ($event) => $event['split'] === $partition));
            $uncertainty[$partition] = (new EventBlockUncertainty)->analyze($events, $partition);
        }
        $scenarios = [];
        foreach (ReplayStressPlan::scenarios() as $name => $assumptions) {
            $events = (new CpiVintageReplay)->stress($dataset, $development['calibration'], $name);
            $partitions = [];
            foreach (['validation', 'holdout'] as $partition) {
                $partitions[$partition] = $this->summary(array_values(array_filter($events, fn ($event) => $event['split'] === $partition)), $baseEvents);
            }
            $scenarios[$name] = ['status' => 'completed', 'counterfactual' => true, 'assumptions' => $assumptions,
                'calibration_hash' => $development['calibration']['fingerprint'], 'labels_unchanged' => true, 'partitions' => $partitions];
        }
        foreach (ReplayStressPlan::unavailable() as $name => $reason) {
            $scenarios[$name] = ['status' => 'unavailable', 'reason' => $reason, 'pnl' => null, 'eligible_for_paper' => false];
        }

        return ['version' => self::VERSION, 'phase' => 'robustness', 'status' => 'completed', 'synthetic' => true,
            'dataset_hash' => $datasetHash, 'specification' => self::specification(),
            'calibration_hash' => $development['calibration']['fingerprint'], 'uncertainty' => $uncertainty, 'scenarios' => $scenarios,
            'uncertainty_scope' => 'baseline_frozen_forecasts_only', 'model_selected' => null,
            'effective_sample_size' => null, 'calibration_accepted' => false, 'pnl' => null,
            'eligible_for_paper' => false, 'execution_authorized' => false,
            'limitations' => ['SYNTHETIC_RESEARCH_ONLY', 'DEPENDENCE_AND_COVERAGE_UNVERIFIED', 'NO_MULTIPLE_TESTING_ADJUSTMENT',
                'PRESPECIFIED_SENSITIVITIES_NOT_INDEPENDENT_HOLDOUTS', 'NO_EXECUTABLE_HISTORY_OR_VERIFIED_FEES']];
    }

    private function summary(array $events, array $baseline): array
    {
        $base = array_column($baseline, null, 'event_id');
        $pairs = $reference = [];
        foreach ($events as $event) {
            $original = $base[$event['event_id']];
            if ($event['outcome'] !== $original['outcome'] || $event['outcome_evidence_id'] !== $original['outcome_evidence_id']) {
                throw new RuntimeException('Stress labels changed.');
            }
            if ($event['forecast']['p_yes'] !== null && $original['forecast']['p_yes'] !== null && $event['outcome'] !== null) {
                $pairs[] = $event;
                $reference[] = $original;
            }
        }
        $scores = new ForecastScores;
        $stressed = $scores->score($pairs);
        $original = $scores->score($reference);
        $deltas = [];
        foreach (['brier_score', 'log_loss'] as $metric) {
            $deltas[$metric] = $stressed[$metric] === null ? null : (string) Decimal::from($stressed[$metric])->minus(Decimal::from($original[$metric]));
        }

        return ['events' => $events, 'raw_all_events' => $scores->score($events), 'calibrated_comparison' => $scores->compare($events),
            'baseline_common_cohort' => ['event_ids' => array_column($pairs, 'event_id'), 'baseline' => $original, 'stressed' => $stressed,
                'stress_minus_baseline' => $deltas]];
    }
}
