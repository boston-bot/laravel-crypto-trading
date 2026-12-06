<?php

return [
    // Native API account-read preflight only. No scheduler or execution gateway.
    'account_reads_enabled' => env('KALSHI_ACCOUNT_READS_ENABLED', false),
];
