<?php

return [
    // Native read-only monitoring. New collection capabilities default off.
    'scheduled_reads_enabled' => env('KALSHI_SCHEDULED_READS_ENABLED', false),
    'history_reads_enabled' => env('KALSHI_HISTORY_READS_ENABLED', false),
    'account_reads_enabled' => env('KALSHI_ACCOUNT_READS_ENABLED', false),
    'market_stream_reads_enabled' => env('KALSHI_MARKET_STREAM_READS_ENABLED', false),
    'fee_contexts_enabled' => env('KALSHI_FEE_CONTEXTS_ENABLED', false),
    // Public order-book paper capture of the pre-registered KXBTC15M L10 rule; never places an order.
    'btc15m_paper_enabled' => env('KALSHI_BTC15M_PAPER_ENABLED', false),
    // Transport-only clock tolerance; never establishes quote freshness or entry eligibility.
    'market_stream_clock_skew_ms' => 250,
];
