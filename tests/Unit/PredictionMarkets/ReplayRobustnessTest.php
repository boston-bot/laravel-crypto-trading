<?php

namespace Tests\Unit\PredictionMarkets;

use App\Services\PredictionMarkets\CpiVintageReplay;
use App\Services\PredictionMarkets\ReplayRobustness;
use App\Services\PredictionMarkets\ReplayStressPlan;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ReplayRobustnessTest extends TestCase
{
    private function fixture(bool $small = false): array
    {
        $data = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/fixtures/prediction-markets/'.($small ? 'cpi-vintages.json' : 'cpi-calibration-vintages.json')), true, 32, JSON_THROW_ON_ERROR);
        $engine = new CpiVintageReplay;
        $development = $engine->run($data, 'development');
        $holdout = $engine->run($data, 'holdout', $development['calibration']);

        return [$data, $development, $holdout];
    }

    public function test_report_is_deterministic_bound_to_all_scenarios_and_never_selects_a_model(): void
    {
        [$data, $development, $holdout] = $this->fixture();
        $builder = new ReplayRobustness;
        $before = json_encode([$data, $development, $holdout]);
        $report = $builder->build($data, $development, $holdout);
        $this->assertSame($report, $builder->build($data, $development, $holdout));
        $this->assertSame($before, json_encode([$data, $development, $holdout]));
        $this->assertSame(array_merge(array_keys(ReplayStressPlan::scenarios()), array_keys(ReplayStressPlan::unavailable())), array_keys($report['scenarios']));
        $this->assertNull($report['model_selected']);
        $this->assertNull($report['pnl']);
        $this->assertFalse($report['calibration_accepted']);
        $this->assertFalse($report['eligible_for_paper']);
        $this->assertFalse($report['execution_authorized']);
        foreach (ReplayStressPlan::unavailable() as $name => $reason) {
            $this->assertSame('unavailable', $report['scenarios'][$name]['status']);
            $this->assertSame($reason, $report['scenarios'][$name]['reason']);
            $this->assertNull($report['scenarios'][$name]['pnl']);
        }
    }

    public function test_source_stress_abstains_without_changing_labels_or_refitting(): void
    {
        [$data, $development, $holdout] = $this->fixture();
        $report = (new ReplayRobustness)->build($data, $development, $holdout);
        foreach (['post_fit_delay_35_days', 'post_fit_source_outage'] as $name) {
            $scenario = $report['scenarios'][$name];
            $this->assertSame($development['calibration']['fingerprint'], $scenario['calibration_hash']);
            $this->assertTrue($scenario['labels_unchanged']);
            $this->assertSame(0, $scenario['partitions']['holdout']['raw_all_events']['scored_events']);
            $this->assertSame(18, $scenario['partitions']['holdout']['raw_all_events']['abstentions']);
            $this->assertNull($scenario['partitions']['holdout']['baseline_common_cohort']['stress_minus_baseline']['log_loss']);
            $this->assertSame(1, $scenario['partitions']['validation']['raw_all_events']['scored_events']);
            $original = array_column($holdout['events'], null, 'event_id');
            foreach ($scenario['partitions']['holdout']['events'] as $event) {
                $this->assertSame($original[$event['event_id']]['outcome'], $event['outcome']);
                $this->assertSame($original[$event['event_id']]['outcome_available_at'], $event['outcome_available_at']);
            }
        }
    }

    public function test_probability_stress_is_fixed_bias_with_full_coverage_and_common_cohort_deltas(): void
    {
        [$data, $development, $holdout] = $this->fixture();
        $report = (new ReplayRobustness)->build($data, $development, $holdout);
        $positive = $report['scenarios']['positive_probability_bias_10pp']['partitions']['holdout'];
        $negative = $report['scenarios']['negative_probability_bias_10pp']['partitions']['holdout'];
        $this->assertSame('0.420000000000000000', $positive['events'][0]['forecast']['p_yes']);
        $this->assertSame('0.220000000000000000', $negative['events'][0]['forecast']['p_yes']);
        $this->assertSame('counterfactual_probability_stress', $positive['events'][0]['forecast']['status']);
        $this->assertSame(18, $positive['raw_all_events']['scored_events']);
        $this->assertSame(18, $positive['calibrated_comparison']['calibrated_all_events']['abstentions']);
        $this->assertSame(0, $positive['calibrated_comparison']['scored_events']);
        $this->assertSame(18, $negative['calibrated_comparison']['scored_events']);
        $this->assertSame(array_column($holdout['events'], 'event_id'), $positive['baseline_common_cohort']['event_ids']);
    }

    public function test_holdout_labels_cannot_change_validation_uncertainty_or_the_saved_calibration(): void
    {
        [$data, $development, $holdout] = $this->fixture();
        $first = (new ReplayRobustness)->build($data, $development, $holdout);
        $data['releases'][78]['value'] = '9.9';
        $engine = new CpiVintageReplay;
        $changedDevelopment = $engine->run($data, 'development');
        $changedHoldout = $engine->run($data, 'holdout', $changedDevelopment['calibration']);
        $changed = (new ReplayRobustness)->build($data, $changedDevelopment, $changedHoldout);
        $this->assertSame($first['uncertainty']['validation'], $changed['uncertainty']['validation']);
        $this->assertSame($development['calibration'], $changedDevelopment['calibration']);
        $this->assertNotSame($first['uncertainty']['holdout'], $changed['uncertainty']['holdout']);
    }

    public function test_fixed_probability_bias_clamps_to_the_unit_interval_without_changing_labels(): void
    {
        [$data] = $this->fixture();
        foreach ([['0.5', 'positive_probability_bias_10pp', '1'], ['0.1', 'negative_probability_bias_10pp', '0']] as [$value, $scenario, $expected]) {
            $variant = $data;
            foreach ($variant['releases'] as &$release) {
                if ($release['vintage'] === 'initial') {
                    $release['value'] = $value;
                }
            }
            unset($release);
            $engine = new CpiVintageReplay;
            $development = $engine->run($variant, 'development');
            $events = $engine->stress($variant, $development['calibration'], $scenario);
            $this->assertSame($expected, $events[0]['forecast']['p_yes']);
            $this->assertSame($value === '0.5' ? '1' : '0', $events[0]['outcome']);
        }
    }

    public function test_small_cohorts_keep_interval_bounds_unknown_and_metadata_or_coverage_mismatches_fail(): void
    {
        [$data, $development, $holdout] = $this->fixture(true);
        $report = (new ReplayRobustness)->build($data, $development, $holdout);
        $block = $report['uncertainty']['holdout']['comparisons']['raw_minus_half']['block_months'][1];
        $this->assertSame('unavailable', $block['status']);
        $this->assertNull($block['metrics']['brier']['lower']);
        foreach (['version', 'dataset_hash', 'events'] as $field) {
            $bad = $holdout;
            $bad[$field] = $field === 'events' ? [] : 'changed';
            try {
                (new ReplayRobustness)->build($data, $development, $bad);
                $this->fail('Mismatched result accepted');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(RuntimeException::class);
        (new CpiVintageReplay)->stress($data, $development['calibration'], 'unregistered_scenario');
    }
}
