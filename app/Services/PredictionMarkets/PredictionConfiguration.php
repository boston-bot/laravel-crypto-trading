<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use RuntimeException;

final class PredictionConfiguration
{
    public function validate(): void
    {
        foreach (['enabled', 'paper_enabled', 'historical_replay_enabled', 'prospective_research_enabled', 'cpi_release_archives_enabled', 'market_observations_enabled', 'documents_enabled', 'fee_changes_enabled', 'document_imports_enabled'] as $key) {
            if (! is_bool(config("prediction_markets.$key"))) {
                throw new RuntimeException('Prediction market flag '.$key.' must be boolean; got '.get_debug_type(config("prediction_markets.$key")));
            }
        }
        if (config('prediction_markets.paper_enabled') && ! config('prediction_markets.enabled')) {
            throw new RuntimeException('Fixture paper requires the prediction module.');
        }
        FixturePaperPolicy::make();
        foreach (['quote_max_age_seconds', 'max_pages', 'max_markets'] as $key) {
            if (! is_int(config("prediction_markets.$key")) || config("prediction_markets.$key") < 1) {
                throw new RuntimeException('Invalid prediction market bound.');
            }
        }
        $categories = config('prediction_markets.categories');
        if (! is_array($categories) || $categories === [] || array_diff($categories, ['macroeconomic', 'monetary_policy', 'corporate_earnings'])) {
            throw new RuntimeException('Unsupported prediction market categories.');
        }
    }
}
