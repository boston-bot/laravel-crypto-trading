<?php

return [
    'enabled' => env('PREDICTION_MARKETS_ENABLED', false),
    'paper_enabled' => env('PREDICTION_MARKETS_PAPER_ENABLED', false),
    'historical_replay_enabled' => env('PREDICTION_MARKETS_HISTORICAL_REPLAY_ENABLED', false),
    'prospective_research_enabled' => env('PREDICTION_MARKETS_PROSPECTIVE_RESEARCH_ENABLED', false),
    'cpi_release_archives_enabled' => env('PREDICTION_MARKETS_CPI_RELEASE_ARCHIVES_ENABLED', false),
    'market_observations_enabled' => env('PREDICTION_MARKETS_OBSERVATIONS_ENABLED', false),
    'documents_enabled' => env('PREDICTION_MARKETS_DOCUMENTS_ENABLED', false),
    'fee_changes_enabled' => env('PREDICTION_MARKETS_FEE_CHANGES_ENABLED', false),
    'document_imports_enabled' => env('PREDICTION_MARKETS_DOCUMENT_IMPORTS_ENABLED', false),
    // Explicit research and isolated fixture paper only; no scheduled or real-market simulation.
    'paper_starting_cash' => '100',
    'paper_event_loss_pct' => '2',
    'paper_group_loss_pct' => '5',
    'paper_total_loss_pct' => '15',
    'paper_drawdown_pct' => '10',
    'categories' => ['macroeconomic', 'monetary_policy', 'corporate_earnings'],
    'quote_max_age_seconds' => 60,
    'max_pages' => 10,
    'max_markets' => 75,
    // Reviewed calculation assumptions, frozen in each study; never an account fee entitlement.
    'kalshi_fee_model' => [
        'version' => 'kalshi_quadratic_2026_07_07_v1',
        'rounding_version' => 'kalshi_fill_rounding_2026_12_06_v1',
        'taker_coefficient' => '0.07',
        'maker_factors' => ['quadratic' => '0', 'quadratic_with_maker_fees' => '0.25', 'quadratic_with_combo_maker_fees' => '0.5'],
        'schedule_source' => 'https://kalshi.com/docs/kalshi-fee-schedule.pdf',
        'rounding_source' => 'https://docs.kalshi.com/getting_started/fee_rounding',
    ],
];
