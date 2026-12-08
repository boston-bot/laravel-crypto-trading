<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;

/** Descriptive scores only; empty cohorts are unknown and clipping affects log loss alone. */
final class ForecastScores
{
    public const VERSION = 'forecast_brier_log_reliability_v2';

    public function score(array $events, bool $calibrated = false): array
    {
        $brier = $log = Decimal::from('0');
        $scored = $abstained = $unresolved = $clipped = 0;
        $bins = array_fill(0, 5, ['count' => 0, 'p_sum' => '0', 'y_sum' => '0']);
        $loss = new DecimalLogLoss;
        foreach ($events as $event) {
            $p = $calibrated ? $event['calibrated_forecast']['p_yes'] : $event['forecast']['p_yes'];
            $y = $event['outcome'];
            $abstained += $p === null ? 1 : 0;
            $unresolved += $y === null ? 1 : 0;
            if ($p === null || $y === null) {
                continue;
            }
            $score = $loss->loss($p, $y);
            $scored++;
            $clipped += $score['clipped'] ? 1 : 0;
            $error = Decimal::from($p)->minus(Decimal::from($y));
            $brier = $brier->plus($error->multipliedBy($error));
            $log = $log->plus(Decimal::from($score['value']));
            $index = self::bin($p);
            $bins[$index]['count']++;
            $bins[$index]['p_sum'] = (string) Decimal::from($bins[$index]['p_sum'])->plus(Decimal::from($p));
            $bins[$index]['y_sum'] = (string) Decimal::from($bins[$index]['y_sum'])->plus(Decimal::from($y));
        }
        $reliability = [];
        foreach ($bins as $index => $bin) {
            $n = Decimal::from((string) max(1, $bin['count']));
            $reliability[] = ['lower' => ['0', '0.2', '0.4', '0.6', '0.8'][$index],
                'upper' => ['0.2', '0.4', '0.6', '0.8', '1'][$index], 'upper_inclusive' => $index === 4,
                'count' => $bin['count'], 'mean_probability' => $bin['count'] ? (string) Decimal::from($bin['p_sum'])->dividedBy($n, 18) : null,
                'observed_frequency' => $bin['count'] ? (string) Decimal::from($bin['y_sum'])->dividedBy($n, 18) : null];
        }

        return ['version' => self::VERSION, 'events' => count($events), 'scored_events' => $scored, 'abstentions' => $abstained,
            'unresolved' => $unresolved, 'coverage' => $events === [] ? null : (string) Decimal::from((string) $scored)->dividedBy(Decimal::from((string) count($events)), 18),
            'brier_score' => $scored ? (string) $brier->dividedBy(Decimal::from((string) $scored), 18) : null,
            'log_loss' => $scored ? (string) $log->dividedBy(Decimal::from((string) $scored), 18) : null,
            'log_loss_unit' => 'nats', 'log_loss_epsilon' => DecimalLogLoss::EPSILON, 'log_loss_clipped_events' => $clipped,
            'half_probability_brier_same_cohort' => $scored ? '0.250000000000000000' : null,
            'half_probability_log_loss_same_cohort' => $scored ? (string) Decimal::from($loss->loss('0.5', '1')['value'])->dividedBy(Decimal::from('1'), 18) : null,
            'reliability' => $reliability, 'calibration' => $calibrated ? 'frozen_synthetic_histogram_not_accepted' : 'raw_baseline_descriptive_reliability',
            'independent_event_count' => null, 'minimum_independent_events_for_review' => 100];
    }

    public function compare(array $events): array
    {
        $cohort = array_values(array_filter($events, fn ($event) => $event['forecast']['p_yes'] !== null
            && $event['calibrated_forecast']['p_yes'] !== null && $event['outcome'] !== null));

        return ['event_ids' => array_column($cohort, 'event_id'), 'scored_events' => count($cohort), 'partition_events' => count($events),
            'raw' => $this->score($cohort), 'calibrated' => $this->score($cohort, true),
            'calibrated_all_events' => $this->score($events, true), 'calibration_accepted' => false];
    }

    public static function bin(mixed $probability): int
    {
        $p = DecimalLogLoss::probability($probability);
        foreach (['0.2', '0.4', '0.6', '0.8'] as $i => $bound) {
            if ($p->isLessThan($bound)) {
                return $i;
            }
        }

        return 4;
    }
}
