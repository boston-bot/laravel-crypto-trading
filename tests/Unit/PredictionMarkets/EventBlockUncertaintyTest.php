<?php

namespace Tests\Unit\PredictionMarkets;

use App\Services\PredictionMarkets\EventBlockUncertainty;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class EventBlockUncertaintyTest extends TestCase
{
    private function events(): array
    {
        $events = [];
        for ($month = 1; $month <= 12; $month++) {
            $period = sprintf('2020-%02d', $month);
            $events[] = ['event_id' => 'e-'.$period, 'period' => $period, 'split' => 'holdout', 'as_of' => $period.'-09T00:00:00Z',
                'forecast' => ['p_yes' => '0.75'], 'calibrated_forecast' => ['p_yes' => '0.5'], 'outcome' => '1'];
        }

        return $events;
    }

    public function test_constant_paired_differences_have_exact_intervals_and_deterministic_draws(): void
    {
        $engine = new EventBlockUncertainty;
        $events = $this->events();
        $result = $engine->analyze($events, 'holdout');
        $this->assertSame($result, $engine->analyze(array_reverse($events), 'holdout'));
        $this->assertSame(12, $result['event_groups']);
        $this->assertNull($result['effective_sample_size']);
        $this->assertFalse($result['independence_verified']);
        $this->assertFalse($result['coverage_guarantee']);
        foreach ([1, 3] as $months) {
            $raw = $result['comparisons']['raw_minus_half']['block_months'][$months];
            $calibrated = $result['comparisons']['calibrated_minus_raw']['block_months'][$months];
            $this->assertSame('descriptive', $raw['status']);
            $this->assertSame('-0.187500000000000000', $raw['metrics']['brier']['point_difference']);
            $this->assertSame('-0.187500000000000000', $raw['metrics']['brier']['lower']);
            $this->assertSame('-0.187500000000000000', $raw['metrics']['brier']['upper']);
            $this->assertSame('-0.405465108108164382', $raw['metrics']['log_loss']['lower']);
            $this->assertSame('0.405465108108164382', $calibrated['metrics']['log_loss']['upper']);
            $this->assertSame($raw['resample_plan_hash'], $calibrated['resample_plan_hash']);
            $this->assertSame(256, $raw['replicates']);
        }
        $this->assertSame(4, $result['comparisons']['raw_minus_half']['block_months'][3]['calendar_blocks']);
    }

    public function test_related_contracts_are_averaged_within_month_without_inflating_event_count(): void
    {
        $events = $this->events();
        $other = $events[0];
        $other['event_id'] = 'related-contract';
        $other['forecast']['p_yes'] = '0.25';
        $events[] = $other;
        $result = (new EventBlockUncertainty)->analyze($events, 'holdout');
        $this->assertSame(13, $result['input_rows']);
        $this->assertSame(12, $result['event_groups']);
        $comparison = $result['comparisons']['raw_minus_half'];
        $this->assertCount(2, $comparison['group_scores']['2020-01']['contract_ids']);
        $this->assertSame('0.062500000000000000000000000000000000', $comparison['group_scores']['2020-01']['mean_paired_difference']['brier']);
        $this->assertSame('-0.166666666666666667', $comparison['block_months'][1]['metrics']['brier']['point_difference']);
        // Many related contracts in one release are still only one event group.
        $events = [];
        for ($i = 0; $i < 20; $i++) {
            $row = $other;
            $row['event_id'] = 'contract-'.$i;
            $events[] = $row;
        }
        $small = (new EventBlockUncertainty)->analyze($events, 'holdout');
        $this->assertSame(1, $small['event_groups']);
        $this->assertSame('unavailable', $small['comparisons']['raw_minus_half']['block_months'][1]['status']);
        $this->assertNull($small['comparisons']['raw_minus_half']['block_months'][1]['metrics']['brier']['lower']);
    }

    public function test_nonconstant_percentiles_match_an_independent_python_fraction_reference(): void
    {
        $events = $this->events();
        foreach ($events as $i => &$event) {
            $event['outcome'] = $i % 2 === 0 ? '1' : '0';
        }
        unset($event);
        $comparison = (new EventBlockUncertainty)->analyze($events, 'holdout')['comparisons']['raw_minus_half'];
        // Independent hashlib/Fraction implementation, 256 samples, nearest ranks 7 and 250.
        $this->assertSame('-0.062500000000000000', $comparison['block_months'][1]['metrics']['brier']['lower']);
        $this->assertSame('0.187500000000000000', $comparison['block_months'][1]['metrics']['brier']['upper']);
        $this->assertSame('-0.020833333333333333', $comparison['block_months'][3]['metrics']['brier']['lower']);
        $this->assertSame('0.145833333333333333', $comparison['block_months'][3]['metrics']['brier']['upper']);
    }

    public function test_missing_groups_keep_calendar_boundaries_and_common_cohorts(): void
    {
        $events = $this->events();
        $events[1]['outcome'] = null;
        $events[2]['calibrated_forecast']['p_yes'] = null;
        $result = (new EventBlockUncertainty)->analyze($events, 'holdout');
        $raw = $result['comparisons']['raw_minus_half'];
        $calibrated = $result['comparisons']['calibrated_minus_raw'];
        $this->assertSame(11, $raw['eligible_groups']);
        $this->assertSame(10, $calibrated['eligible_groups']);
        $this->assertSame(['2020-02', '2020-03'], $calibrated['excluded_groups']);
        $this->assertSame(['2020-01', '2020-04', '2020-07', '2020-10'], $calibrated['block_months'][3]['block_ids']);
        $this->assertSame(1, $calibrated['block_months'][3]['partial_blocks']);
        $this->assertSame('unavailable', $calibrated['block_months'][3]['status']);
        $empty = (new EventBlockUncertainty)->analyze([], 'validation');
        $this->assertNull($empty['comparisons']['raw_minus_half']['block_months'][1]['metrics']['log_loss']['point_difference']);
    }

    public function test_duplicate_snapshots_mixed_partitions_and_oversize_inputs_are_refused(): void
    {
        $events = $this->events();
        $duplicate = array_merge($events, [$events[0]]);
        $mixed = $events;
        $mixed[0]['split'] = 'validation';
        $invalid = $events;
        $invalid[0]['period'] = '2020-13';
        foreach ([$duplicate, $mixed, $invalid, array_fill(0, 241, $events[0])] as $rows) {
            try {
                (new EventBlockUncertainty)->analyze($rows, 'holdout');
                $this->fail('Invalid uncertainty rows accepted');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
