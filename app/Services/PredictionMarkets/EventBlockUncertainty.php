<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use RuntimeException;

/** Descriptive paired calendar-block bootstrap; neither independence nor interval coverage is established. */
final class EventBlockUncertainty
{
    public const VERSION = 'paired_cpi_calendar_block_bootstrap_v1';

    public const REPLICATES = 256;

    public const MINIMUM_GROUPS = 12;

    public const MINIMUM_BLOCKS = 4;

    public const SEED = 'cpi_fixture_uncertainty_plan_v1';

    public function analyze(array $events, string $partition): array
    {
        if (! in_array($partition, ['validation', 'holdout'], true) || ! array_is_list($events) || count($events) > 240) {
            throw new RuntimeException('Invalid uncertainty partition or size.');
        }
        $seen = $allGroups = $values = [];
        $loss = new DecimalLogLoss;
        foreach ($events as $event) {
            $period = $event['period'] ?? null;
            $id = $event['event_id'] ?? null;
            if (! is_string($period) || ! preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D', $period)
                || ! is_string($id) || $id === '' || strlen($id) > 96 || isset($seen[$id]) || ($event['split'] ?? null) !== $partition) {
                throw new RuntimeException('Duplicate or unscoped uncertainty event.');
            }
            if (CpiVintageDataset::time($event['as_of'])->format('Y-m') < $period) {
                throw new RuntimeException('Uncertainty event precedes its reference period.');
            }
            $seen[$id] = true;
            $allGroups[$period] = true;
            $p = $event['forecast']['p_yes'];
            $q = $event['calibrated_forecast']['p_yes'];
            $y = $event['outcome'];
            if ($p !== null) {
                DecimalLogLoss::probability($p);
            }
            if ($q !== null) {
                DecimalLogLoss::probability($q);
            }
            if ($y !== null && ! in_array($y, ['0', '1'], true)) {
                throw new RuntimeException('Invalid uncertainty outcome.');
            }
            if ($p === null || $y === null) {
                continue;
            }
            $raw = $this->scores($loss, $p, $y);
            $half = $this->scores($loss, '0.5', $y);
            $this->append($values, 'raw_minus_half', $period, $id, $raw, $half);
            if ($q !== null) {
                $calibrated = $this->scores($loss, $q, $y);
                $this->append($values, 'calibrated_minus_raw', $period, $id, $calibrated, $raw);
                $this->append($values, 'calibrated_minus_half', $period, $id, $calibrated, $half);
            }
        }
        ksort($allGroups);
        $comparisons = [];
        foreach (['raw_minus_half', 'calibrated_minus_raw', 'calibrated_minus_half'] as $comparison) {
            $groups = $values[$comparison] ?? [];
            ksort($groups);
            $means = $audits = [];
            foreach ($groups as $period => $contracts) {
                ksort($contracts);
                $sums = ['brier' => Decimal::from('0'), 'log_loss' => Decimal::from('0')];
                foreach ($contracts as $scores) {
                    foreach ($sums as $metric => $sum) {
                        $sums[$metric] = $sum->plus($scores[$metric]);
                    }
                }
                foreach ($sums as $metric => $sum) {
                    $means[$period][$metric] = $sum->dividedBy(Decimal::from((string) count($contracts)), 36);
                }
                $audits[$period] = ['contract_ids' => array_keys($contracts), 'mean_paired_difference' => array_map(fn ($v) => (string) $v, $means[$period])];
            }
            $blocks = [];
            foreach ([1, 3] as $months) {
                $blocks[(string) $months] = $this->bootstrap($means, $partition, $months);
            }
            $comparisons[$comparison] = ['eligible_groups' => count($groups), 'excluded_groups' => array_values(array_diff(array_keys($allGroups), array_keys($groups))),
                'group_scores' => $audits, 'block_months' => $blocks];
        }

        return ['version' => self::VERSION, 'partition' => $partition, 'input_rows' => count($events), 'event_groups' => count($allGroups),
            'group_unit' => 'cpi_reference_month', 'within_group_weight' => 'equal_contract_mean', 'across_groups_weight' => 'equal_month',
            'comparisons' => $comparisons, 'lower_difference_is_better' => true, 'effective_sample_size' => null,
            'independence_verified' => false, 'coverage_guarantee' => false, 'calibration_accepted' => false,
            'limitations' => ['SYNTHETIC_CONDITIONAL_INTERVALS', 'SERIAL_DEPENDENCE_UNVERIFIED', 'BLOCK_LENGTH_NOT_VALIDATED',
                'FINITE_RESAMPLING', 'MULTIPLE_COMPARISONS_NOT_ADJUSTED', 'NOT_MODEL_TRAINING_UNCERTAINTY']];
    }

    private function scores(DecimalLogLoss $loss, string $p, string $y): array
    {
        $error = Decimal::from($p)->minus(Decimal::from($y));

        return ['brier' => $error->multipliedBy($error), 'log_loss' => Decimal::from($loss->loss($p, $y)['value'])];
    }

    private function append(array &$values, string $comparison, string $period, string $id, array $left, array $right): void
    {
        foreach (['brier', 'log_loss'] as $metric) {
            $values[$comparison][$period][$id][$metric] = $left[$metric]->minus($right[$metric]);
        }
    }

    private function bootstrap(array $means, string $partition, int $months): array
    {
        $blocks = [];
        $point = ['brier' => Decimal::from('0'), 'log_loss' => Decimal::from('0')];
        foreach ($means as $period => $scores) {
            $month = (int) substr($period, 5, 2);
            $key = substr($period, 0, 4).'-'.sprintf('%02d', intdiv($month - 1, $months) * $months + 1);
            $blocks[$key][$period] = $scores;
            foreach ($point as $metric => $sum) {
                $point[$metric] = $sum->plus($scores[$metric]);
            }
        }
        $base = ['status' => 'unavailable', 'groups' => count($means), 'calendar_blocks' => count($blocks),
            'partial_blocks' => count(array_filter($blocks, fn ($block) => count($block) < $months)),
            'block_ids' => array_keys($blocks), 'replicates' => self::REPLICATES, 'central_percentile_mass' => '0.95',
            'quantile_method' => 'nearest_rank', 'seed' => self::SEED, 'resample_plan_hash' => null, 'metrics' => []];
        foreach ($point as $metric => $sum) {
            $base['metrics'][$metric] = ['point_difference' => $means === [] ? null : (string) $sum->dividedBy(Decimal::from((string) count($means)), 18),
                'lower' => null, 'upper' => null];
        }
        if (count($means) < self::MINIMUM_GROUPS || count($blocks) < self::MINIMUM_BLOCKS) {
            return $base + ['reason' => 'INSUFFICIENT_EVENT_GROUPS_OR_BLOCKS'];
        }
        $plan = hash_init('sha256');
        $draws = ['brier' => [], 'log_loss' => []];
        $seed = self::SEED.'|'.$partition.'|'.$months.'|'.implode(',', array_keys($blocks));
        $blocks = array_values($blocks);
        for ($replicate = 0; $replicate < self::REPLICATES; $replicate++) {
            $sums = ['brier' => Decimal::from('0'), 'log_loss' => Decimal::from('0')];
            $n = 0;
            for ($draw = 0; $draw < count($blocks); $draw++) {
                $index = $this->index($seed, $replicate, $draw, count($blocks));
                hash_update($plan, $index.',');
                foreach ($blocks[$index] as $scores) {
                    $n++;
                    foreach ($sums as $metric => $sum) {
                        $sums[$metric] = $sum->plus($scores[$metric]);
                    }
                }
            }
            foreach ($sums as $metric => $sum) {
                $draws[$metric][] = $sum->dividedBy(Decimal::from((string) $n), 36);
            }
        }
        foreach ($draws as $metric => $samples) {
            usort($samples, fn ($a, $b) => $a->compareTo($b));
            $lower = intdiv(self::REPLICATES + 39, 40) - 1;
            $upper = intdiv(39 * self::REPLICATES + 39, 40) - 1;
            $base['metrics'][$metric]['lower'] = (string) $samples[$lower]->dividedBy(Decimal::from('1'), 18);
            $base['metrics'][$metric]['upper'] = (string) $samples[$upper]->dividedBy(Decimal::from('1'), 18);
        }
        $base['status'] = 'descriptive';
        $base['resample_plan_hash'] = hash_final($plan);

        return $base;
    }

    /** 28-bit integers plus rejection sampling avoid floats, modulo bias and global RNG state. */
    private function index(string $seed, int $replicate, int $draw, int $count): int
    {
        $limit = intdiv(268435456, $count) * $count;
        for ($attempt = 0; $attempt < 32; $attempt++) {
            $value = hexdec(substr(hash('sha256', $seed.'|'.$replicate.'|'.$draw.'|'.$attempt), 0, 7));
            if ($value < $limit) {
                return $value % $count;
            }
        }
        throw new RuntimeException('Deterministic resampling index unavailable.');
    }
}
