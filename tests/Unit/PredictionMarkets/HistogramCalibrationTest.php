<?php

namespace Tests\Unit\PredictionMarkets;

use App\Services\PredictionMarkets\CpiVintageReplay;
use App\Services\PredictionMarkets\HistogramCalibration;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class HistogramCalibrationTest extends TestCase
{
    private function dataset(bool $small = false): array
    {
        $path = dirname(__DIR__, 3).'/resources/fixtures/prediction-markets/'.($small ? 'cpi-vintages.json' : 'cpi-calibration-vintages.json');

        return json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    }

    public function test_fit_is_chronological_frozen_and_used_only_for_validation_and_holdout(): void
    {
        $engine = new CpiVintageReplay;
        $data = $this->dataset();
        $development = $engine->run($data, 'development');
        $artifact = $development['calibration'];
        $this->assertSame('fitted', $artifact['status']);
        $this->assertSame('2023-02-09T13:29:59Z', $artifact['fit_as_of']);
        $this->assertSame(17, $artifact['sample_size']);
        $this->assertContains('fixture-cpi-2022-04', $artifact['excluded_event_ids']);
        foreach ($artifact['training_rows'] as $row) {
            $this->assertLessThan($artifact['fit_as_of'], $row['outcome_available_at']);
            $this->assertStringStartsWith('fixture-cpi-', $row['event_id']);
        }
        foreach ($development['events'] as $event) {
            if (in_array($event['split'], ['train', 'calibration'], true)) {
                $this->assertNull($event['calibrated_forecast']['p_yes']);
            }
        }
        $holdout = $engine->run($data, 'holdout', $artifact);
        $this->assertSame($artifact, $holdout['calibration']);
        $this->assertSame($holdout, $engine->run($data, 'holdout', $artifact));
        $this->assertNotEmpty($holdout['calibration_evaluation']['holdout']['event_ids']);
        $this->assertFalse($holdout['calibration_accepted']);
        $this->assertNull($holdout['pnl']);
        $this->assertFalse($holdout['eligible_for_paper']);
        $this->assertFalse($holdout['execution_authorized']);
    }

    public function test_validation_and_holdout_outcomes_cannot_change_fit_or_their_own_forecast(): void
    {
        $engine = new CpiVintageReplay;
        $data = $this->dataset();
        $original = $engine->run($data, 'development');
        $originalHoldout = $engine->run($data, 'holdout', $original['calibration']);
        // First validation target: its label can change scores but not the frozen calibration or its own prediction.
        $data['releases'][60]['value'] = '9.9';
        $data['releases'][78]['value'] = '9.9';
        $data['releases'][95]['value'] = '-9.9';
        $changed = $engine->run($data, 'development');
        $this->assertSame($original['calibration'], $changed['calibration']);
        $this->assertSame($original['events'][36]['forecast'], $changed['events'][36]['forecast']);
        $this->assertSame($original['events'][36]['calibrated_forecast'], $changed['events'][36]['calibrated_forecast']);
        $changedHoldout = $engine->run($data, 'holdout', $original['calibration']);
        $this->assertSame($originalHoldout['calibration'], $changedHoldout['calibration']);
        $this->assertNotSame($originalHoldout['events'][0]['outcome'], $changedHoldout['events'][0]['outcome']);
    }

    public function test_late_calibration_labels_are_excluded_and_cannot_leak_backwards(): void
    {
        $engine = new CpiVintageReplay;
        $data = $this->dataset();
        $data['releases'][59]['available_at'] = '2024-01-01T00:00:00Z';
        $first = $engine->run($data, 'development');
        $this->assertContains('fixture-cpi-2022-12', $first['calibration']['excluded_event_ids']);
        $this->assertSame(16, $first['calibration']['sample_size']);
        $data['releases'][59]['value'] = '9.9';
        $this->assertSame($first['calibration'], $engine->run($data, 'development')['calibration']);
    }

    public function test_small_sample_and_unseen_bins_abstain_without_extrapolating(): void
    {
        $engine = new CpiVintageReplay;
        $small = $engine->run($this->dataset(true), 'development');
        $this->assertSame('unavailable', $small['calibration']['status']);
        $this->assertSame(5, $small['calibration']['sample_size']);
        $this->assertSame(0, $small['calibration_evaluation']['validation']['scored_events']);
        $this->assertNull($small['calibration_evaluation']['validation']['calibrated']['log_loss']);
        $large = $engine->run($this->dataset(), 'development');
        $event = ['split' => 'holdout', 'as_of' => '2025-01-01T00:00:00Z', 'forecast' => ['p_yes' => '0.99']];
        $result = (new HistogramCalibration)->apply($large['calibration'], $event);
        $this->assertNull($result['p_yes']);
        $this->assertSame('CALIBRATION_BIN_UNSUPPORTED', $result['reason']);
    }

    public function test_calibration_cutoff_equality_is_allowed_for_labels_but_not_for_application(): void
    {
        $engine = new CpiVintageReplay;
        $data = $this->dataset();
        $data['releases'][59]['available_at'] = '2023-02-09T13:29:59Z';
        $exact = $engine->run($data, 'development');
        $data['releases'][59]['available_at'] = '2023-02-09T13:30:00Z';
        $later = $engine->run($data, 'development');
        $this->assertSame($exact['calibration']['sample_size'] - 1, $later['calibration']['sample_size']);
        $this->expectException(RuntimeException::class);
        (new HistogramCalibration)->apply($exact['calibration'], ['split' => 'validation', 'as_of' => $exact['calibration']['fit_as_of'], 'forecast' => ['p_yes' => '0.3']]);
    }

    public function test_holdout_requires_a_matching_artifact_and_refuses_changed_bins_or_sources(): void
    {
        $engine = new CpiVintageReplay;
        $data = $this->dataset();
        $artifact = $engine->run($data, 'development')['calibration'];
        foreach ([null, array_replace($artifact, ['bins' => []]), array_replace($artifact, ['source_fingerprint' => str_repeat('0', 64)])] as $bad) {
            try {
                $engine->run($data, 'holdout', $bad);
                $this->fail('Missing or changed artifact accepted');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $data['releases'][50]['value'] = '9.9';
        $this->expectException(RuntimeException::class);
        $engine->run($data, 'holdout', $artifact);
    }

    public function test_smoothing_and_bin_support_use_fixed_exact_counts(): void
    {
        $events = [];
        for ($i = 0; $i < 12; $i++) {
            $events[] = ['event_id' => 'e'.$i, 'split' => 'calibration', 'as_of' => '2020-01-01T00:00:00Z',
                'forecast' => ['p_yes' => '0.3'], 'outcome' => $i < 3 ? '1' : '0', 'input_fingerprint' => str_repeat('0', 64),
                'outcome_evidence_id' => 'label'.$i, 'outcome_available_at' => '2020-01-02T00:00:00Z'];
        }
        $model = new HistogramCalibration;
        $artifact = $model->fit($events, '2020-02-01T00:00:00Z', str_repeat('0', 64));
        $this->assertSame('0.285714285714285714', $artifact['bins'][1]['p_yes']); // (3+1)/(12+2)
        $this->assertNull($artifact['bins'][0]['p_yes']);
        $this->assertSame($artifact, $model->fit($events, '2020-02-01T00:00:00Z', str_repeat('0', 64)));
        $events[] = $events[0];
        $this->expectException(RuntimeException::class);
        $model->fit($events, '2020-02-01T00:00:00Z', str_repeat('0', 64));
    }
}
