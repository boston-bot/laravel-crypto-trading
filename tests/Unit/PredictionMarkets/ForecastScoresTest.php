<?php

namespace Tests\Unit\PredictionMarkets;

use App\Services\PredictionMarkets\DecimalLogLoss;
use App\Services\PredictionMarkets\ForecastScores;
use App\Support\Mcp\Decimal;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ForecastScoresTest extends TestCase
{
    #[DataProvider('referenceLosses')]
    public function test_decimal_natural_log_loss_matches_independent_reference_vectors(string $p, string $y, string $expected, bool $clipped): void
    {
        $result = (new DecimalLogLoss)->loss($p, $y);
        $this->assertSame($expected, (string) Decimal::from($result['value'])->dividedBy(Decimal::from('1'), 18));
        $this->assertSame($clipped, $result['clipped']);
    }

    /** Reference values independently calculated with Python decimal.ln at 80-place precision. */
    public static function referenceLosses(): array
    {
        return [
            ['0.5', '1', '0.693147180559945309', false], ['0.75', '1', '0.287682072451780927', false],
            ['0.75', '0', '1.386294361119890619', false], ['0.01', '1', '4.605170185988091368', false],
            ['0.000000000001', '1', '27.631021115928548208', false],
            ['0.999999999999', '1', '0.000000000001000000', false],
            ['0', '1', '27.631021115928548208', true], ['1', '0', '27.631021115928548208', true],
            ['0', '0', '0.000000000001000000', true], ['1', '1', '0.000000000001000000', true],
            ['0.000000000000000001', '1', '27.631021115928548208', true],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_probabilities_and_unquoted_outcomes_fail_closed(mixed $p, mixed $y): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new DecimalLogLoss)->loss($p, $y);
    }

    public static function invalidInputs(): array
    {
        return [[0.5, '1'], ['-0.1', '1'], ['1.01', '0'], ['NaN', '1'], ['1e-3', '1'],
            ['0.5', 1], ['0.5', true], ['0.5', 'yes'], ['0.5', null], [null, '1']];
    }

    public function test_symmetric_log_loss_exact_brier_and_clipping_only_for_scoring(): void
    {
        $events = [$this->event('a', '0.75', '1'), $this->event('b', '0.75', '0')];
        $score = (new ForecastScores)->score($events);
        $this->assertSame('0.312500000000000000', $score['brier_score']);
        $this->assertSame('0.836988216785835773', $score['log_loss']);
        $this->assertSame('0.693147180559945309', $score['half_probability_log_loss_same_cohort']);
        $this->assertSame(0, $score['log_loss_clipped_events']);
        $events = [$this->event('a', '0', '1'), $this->event('b', '1', '0')];
        $score = (new ForecastScores)->score($events);
        $this->assertSame('1.000000000000000000', $score['brier_score']);
        $this->assertSame('27.631021115928548208', $score['log_loss']);
        $this->assertSame(2, $score['log_loss_clipped_events']);
        $this->assertSame('0', $events[0]['forecast']['p_yes']);
        $this->assertSame('1', $events[1]['forecast']['p_yes']);
    }

    public function test_common_cohort_comparison_reports_abstentions_and_unknown_empty_metrics(): void
    {
        $events = [$this->event('a', '0.75', '1', '0.5'), $this->event('b', '0.1', '0'),
            $this->event('c', '0.9', null, '0.6'), $this->event('d', null, '1')];
        $comparison = (new ForecastScores)->compare($events);
        $this->assertSame(['a'], $comparison['event_ids']);
        $this->assertSame(1, $comparison['scored_events']);
        $this->assertSame(4, $comparison['partition_events']);
        $this->assertSame('0.062500000000000000', $comparison['raw']['brier_score']);
        $this->assertSame('0.250000000000000000', $comparison['calibrated']['brier_score']);
        $this->assertSame(2, $comparison['calibrated_all_events']['abstentions']);
        $this->assertSame(1, $comparison['calibrated_all_events']['unresolved']);
        $this->assertSame('0.250000000000000000', $comparison['calibrated_all_events']['coverage']);
        $empty = (new ForecastScores)->compare([$events[1]]);
        $this->assertNull($empty['raw']['log_loss']);
        $this->assertNull($empty['calibrated']['brier_score']);
        $this->assertNull($empty['raw']['half_probability_log_loss_same_cohort']);
        $this->assertNull($empty['raw']['coverage']);
        $this->assertNull($empty['calibrated']['reliability'][0]['observed_frequency']);
    }

    public function test_fixed_bins_include_their_lower_bound_and_one_in_the_final_bin(): void
    {
        foreach (['0' => 0, '0.199999999999999999' => 0, '0.2' => 1, '0.4' => 2, '0.6' => 3, '0.8' => 4, '1' => 4] as $p => $bin) {
            $this->assertSame($bin, ForecastScores::bin((string) $p));
        }
    }

    private function event(string $id, ?string $p, ?string $y, ?string $calibrated = null): array
    {
        return ['event_id' => $id, 'forecast' => ['p_yes' => $p], 'outcome' => $y, 'calibrated_forecast' => ['p_yes' => $calibrated]];
    }
}
