<?php

namespace Tests\Unit\PredictionMarkets;

use App\Services\PredictionMarkets\CpiVintageDataset;
use App\Services\PredictionMarkets\CpiVintageReplay;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class CpiVintageReplayTest extends TestCase
{
    private function data(): array
    {
        return json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/fixtures/prediction-markets/cpi-vintages.json'), true, 32, JSON_THROW_ON_ERROR);
    }

    public function test_future_targets_and_revisions_cannot_change_an_earlier_forecast(): void
    {
        $data = $this->data();
        $engine = new CpiVintageReplay;
        $first = $engine->run($data, 'development');
        $this->assertSame($first, $engine->run($data, 'development'));
        // The revision is known before the first decision but belongs to a different vintage.
        $data['releases'][48]['value'] = '-9.9';
        // Change the target and future labels; earlier forecast still uses only prior releases.
        $data['releases'][24]['value'] = '9.9';
        $data['releases'][47]['value'] = '-9.9';
        $changed = $engine->run($data, 'development');
        $this->assertSame($first['events'][0]['forecast'], $changed['events'][0]['forecast']);
        $this->assertNotSame($first['events'][0]['outcome'], $changed['events'][0]['outcome']);
        $this->assertSame('2023-12', $first['events'][0]['forecast']['training_cutoff']);
        $this->assertCount(24, $first['events'][0]['forecast']['evidence_ids']);
        $this->assertNotContains('revision-2023-12', $first['events'][0]['forecast']['evidence_ids']);
        $this->assertNotContains('initial-2024-01', $first['events'][0]['forecast']['evidence_ids']);
        $this->assertSame('0.346153846153846154', $first['events'][0]['forecast']['p_yes']);
    }

    public function test_availability_boundary_delay_missing_values_and_insufficient_history_abstain(): void
    {
        $data = $this->data();
        $engine = new CpiVintageReplay;
        $original = $engine->run($data, 'development');
        $events = array_column($original['events'], null, 'period');
        $this->assertSame('abstain', $events['2024-08']['forecast']['status']);
        $this->assertSame('abstain', $events['2025-03']['forecast']['status']);
        $this->assertNull($events['2025-02']['outcome']);
        $data['releases'][23]['available_at'] = $data['events'][0]['as_of'];
        $this->assertSame('descriptive_baseline', $engine->run($data, 'development')['events'][0]['forecast']['status']);
        $data['releases'][23]['available_at'] = '2024-02-09T13:30:01Z';
        $this->assertSame('abstain', $engine->run($data, 'development')['events'][0]['forecast']['status']);
        $data = $this->data();
        foreach (range(0, 12) as $index) {
            $data['releases'][$index]['value'] = null;
        }
        $forecast = $engine->run($data, 'development')['events'][0]['forecast'];
        $this->assertSame(11, $forecast['sample_size']);
        $this->assertSame(['INSUFFICIENT_SAMPLE'], $forecast['reasons']);
    }

    public function test_exact_brier_reliability_and_common_cohort_benchmark_with_strict_threshold(): void
    {
        $data = $this->data();
        foreach ($data['releases'] as $index => $row) {
            $data['releases'][$index]['value'] = $index % 2 ? '0.4' : '0.3';
        }
        $result = (new CpiVintageReplay)->run($data, 'development');
        $metric = $result['metrics_by_split']['train'];
        $this->assertSame('0.500000000000000000', $result['events'][0]['forecast']['p_yes']);
        $this->assertSame('0', $result['events'][0]['outcome']); // Equality is not greater-than.
        $this->assertSame('0.250000000000000000', $metric['brier_score']);
        $this->assertSame($metric['brier_score'], $metric['half_probability_brier_same_cohort']);
        $this->assertSame(6, $metric['reliability'][2]['count']);
        $this->assertSame('0.500000000000000000', $metric['reliability'][2]['observed_frequency']);
        $this->assertNull($metric['reliability'][0]['mean_probability']);
        $this->assertNull($metric['independent_event_count']);
        $this->assertFalse($result['calibration_accepted']);
        $this->assertNull($result['pnl']);
        $this->assertFalse($result['eligible_for_paper']);
        $this->assertFalse($result['execution_authorized']);
        $this->assertCount(18, $result['events']);
        $holdout = (new CpiVintageReplay)->run($data, 'holdout', $result['calibration']);
        $this->assertCount(6, $holdout['events']);
        $this->assertSame(['holdout'], array_keys($holdout['metrics_by_split']));
    }

    public function test_empty_scored_cohort_keeps_metrics_unknown_instead_of_zero(): void
    {
        $data = $this->data();
        foreach ($data['releases'] as &$row) {
            $row['value'] = null;
        }
        unset($row);
        $metric = (new CpiVintageReplay)->run($data, 'development')['metrics_by_split']['train'];
        $this->assertNull($metric['brier_score']);
        $this->assertNull($metric['half_probability_brier_same_cohort']);
        $this->assertSame(6, $metric['abstentions']);
        $this->assertSame(6, $metric['unresolved']);
        $this->assertSame('0.000000000000000000', $metric['coverage']);
    }

    #[DataProvider('invalidData')]
    public function test_malformed_current_vintage_ambiguous_and_leaking_datasets_are_rejected(string $path, mixed $value): void
    {
        $data = $this->data();
        $keys = explode('.', $path);
        $reference = &$data;
        foreach ($keys as $key) {
            $reference = &$reference[$key];
        }
        $reference = $value;
        $this->expectException(RuntimeException::class);
        (new CpiVintageDataset)->validate($data);
    }

    public static function invalidData(): array
    {
        return [
            ['synthetic', false], ['version', 'bls_current_cpi_v1'], ['metric', 'cpi_index'],
            ['releases.0.value', 0.3], ['releases.0.available_at', '2022-02-09T00:00:00Z'],
            ['releases.0.published_at', '2022-02-30T00:00:00Z'], ['releases.0.available_at', '2027-01-01T00:00:00Z'],
            ['releases.0.vintage', 'current_at_retrieval'], ['releases.1.id', 'initial-2022-01'],
            ['releases.0.source_uri', 'https://untrusted.example/data'], ['releases.48.vintage', 'initial'],
            ['releases.48.published_at', '2024-01-01T00:00:00Z'],
            ['events.0.as_of', '2024-02-10T13:30:00Z'], ['events.1.split', 'holdout'],
            ['events.1.period', '2024-01'], ['events.0.operator', '>='], ['events.0.threshold', 'NaN'],
            ['events.0.split', 'holdout'], ['score_as_of', '2024-02-01T00:00:00Z'],
        ];
    }
}
