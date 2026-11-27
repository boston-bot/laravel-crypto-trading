<?php

return [
    'enabled' => filter_var(env('MCP_STRATEGY_EXPERIMENTS_ENABLED', false), FILTER_VALIDATE_BOOL),
    'forward_signals_enabled' => filter_var(env('MCP_FORWARD_SIGNAL_COHORT_ENABLED', false), FILTER_VALIDATE_BOOL),
];
