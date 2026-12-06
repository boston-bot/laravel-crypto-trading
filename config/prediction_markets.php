<?php

return [
    'enabled' => env('PREDICTION_MARKETS_ENABLED', false),
    'paper_enabled' => env('PREDICTION_MARKETS_PAPER_ENABLED', false),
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
];
