<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

/** Fixed before scoring. No custom scenario, threshold, policy or order input is accepted. */
final class ReplayStressPlan
{
    public const VERSION = 'cpi_forecast_stress_plan_v1';

    public static function scenarios(): array
    {
        return [
            'post_fit_delay_35_days' => ['feature_delay_days' => 35, 'drop_post_fit' => false, 'probability_bias' => '0'],
            'post_fit_source_outage' => ['feature_delay_days' => 0, 'drop_post_fit' => true, 'probability_bias' => '0'],
            'positive_probability_bias_10pp' => ['feature_delay_days' => 0, 'drop_post_fit' => false, 'probability_bias' => '0.10'],
            'negative_probability_bias_10pp' => ['feature_delay_days' => 0, 'drop_post_fit' => false, 'probability_bias' => '-0.10'],
        ];
    }

    public static function unavailable(): array
    {
        return [
            'higher_fees' => 'ACTUAL_FEES_AND_EXECUTABLE_HISTORY_UNVERIFIED',
            'wider_spreads' => 'EXECUTABLE_QUOTE_HISTORY_UNAVAILABLE',
            'lower_depth' => 'EXECUTABLE_DEPTH_HISTORY_UNAVAILABLE',
            'execution_latency' => 'EXECUTABLE_BOOK_SEQUENCE_UNAVAILABLE',
        ];
    }
}
