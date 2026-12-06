<?php

return [
    // Native GET-only monitoring. All new scheduled/history capabilities default off.
    'scheduled_reads_enabled' => env('KALSHI_SCHEDULED_READS_ENABLED', false),
    'history_reads_enabled' => env('KALSHI_HISTORY_READS_ENABLED', false),
    'account_reads_enabled' => env('KALSHI_ACCOUNT_READS_ENABLED', false),
];
