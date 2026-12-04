<?php

return [
    'account_eligibility_enabled' => filter_var(env('ROBINHOOD_MCP_ACCOUNT_ELIGIBILITY_ENABLED', false), FILTER_VALIDATE_BOOL),
    'enabled' => filter_var(env('ROBINHOOD_MCP_ENABLED', false), FILTER_VALIDATE_BOOL),
    'reference_data_enabled' => filter_var(env('ROBINHOOD_MCP_REFERENCE_DATA_ENABLED', false), FILTER_VALIDATE_BOOL),
    'execution_inputs_enabled' => filter_var(env('ROBINHOOD_MCP_EXECUTION_INPUTS_ENABLED', false), FILTER_VALIDATE_BOOL),
    'watchlists_enabled' => filter_var(env('ROBINHOOD_MCP_WATCHLISTS_ENABLED', false), FILTER_VALIDATE_BOOL),
    'earnings_enabled' => filter_var(env('ROBINHOOD_MCP_EARNINGS_ENABLED', false), FILTER_VALIDATE_BOOL),
    // Read-only broker trade-approval setting, recorded with monitoring snapshots for the live submission checks.
    'approval_setting_enabled' => filter_var(env('ROBINHOOD_MCP_APPROVAL_SETTING_ENABLED', false), FILTER_VALIDATE_BOOL),
    'client_id' => env('ROBINHOOD_MCP_CLIENT_ID'),
    'redirect_uri' => env('ROBINHOOD_MCP_REDIRECT_URI'),
    'max_pages' => 20,
    'max_records' => 10000,
    'max_age_seconds' => 300,
    // One MCP session may serve several reads inside BrokerGateway::within(); it is reopened after this many seconds.
    'session_max_seconds' => 120,
    // Minimum local pause after a 429, used when Retry-After is missing, unparseable or shorter.
    'rate_limit_min_backoff_seconds' => 30,
    // Reviewed application code/configuration only. Never populate from model or broker prose.
    'operations' => [
        // Reviewed exact-symbol read-only reference subsets. Neither establishes complete execution eligibility.
        'classification' => [
            'tool' => 'preview_scan', 'reviewed_read_only' => true,
            'fingerprint' => '02372cd21aa2b6bced7b4fb51943f58d60fbeccd76bb33fd8ffbd899ed28a08b',
            'arguments' => ['filters' => [['expression' => 'symbol', 'predicate' => 'ANY_OF']],
                'columns' => [['display_name' => 'Asset type', 'visible' => true]]],
            'filters' => ['symbol' => 'filters.0.values'], 'array_filters' => ['symbol'], 'required_filter' => 'symbol',
            'records' => 'data.result.results', 'total_count' => 'data.result.total_items', 'pagination' => ['kind' => 'single'],
            'normalizer' => 'robinhood_v1', 'exact_symbol' => true, 'strict_symbol' => true, 'coverage' => 'observed_stock_etf_type_only_source_time_unknown',
        ],
        'dividends' => [
            'tool' => 'get_equity_fundamentals', 'reviewed_read_only' => true,
            'fingerprint' => 'e7c30e46f563db99959205d983638a5f712cd74b3b9927fd6b752392433120f1',
            'arguments' => ['bounds' => 'regular'], 'filters' => ['symbol' => 'symbols'], 'array_filters' => ['symbol'], 'required_filter' => 'symbol',
            'records' => 'data.results', 'pagination' => ['kind' => 'single'], 'normalizer' => 'robinhood_v1',
            'exact_symbol' => true, 'strict_symbol' => true, 'coverage' => 'dividend_fields_only_no_complete_action_coverage',
        ],
        // Reviewed app-owned functional schemas, October 18. No broker mutation.
        'tradability' => [
            'tool' => 'get_equity_tradability', 'reviewed_read_only' => true,
            'fingerprint' => 'ed19983123824023cb2476f6b344dc234f9d8da6f20c2cc391b40fd31dee8fa7',
            'account_argument' => 'account_number', 'filters' => ['symbol' => 'symbols'], 'array_filters' => ['symbol'], 'required_filter' => 'symbol',
            'records' => 'data.results', 'pagination' => ['kind' => 'single'], 'normalizer' => 'robinhood_v1',
            'exact_symbol' => true, 'coverage' => 'account_equity_tradability_only',
        ],
        'price_book' => [
            'tool' => 'get_equity_price_book', 'reviewed_read_only' => true,
            'fingerprint' => '87c85f4d4e7b8bf62bbcc20d48e2706ce3f0ec145ea99ce010846405bc5268e4',
            'semantic_fingerprint' => 'dd76d07a755062e252175451ccf92f050be453c404de990f637c94563e5d5e60',
            'filters' => ['symbol' => 'symbols'], 'array_filters' => ['symbol'], 'required_filter' => 'symbol',
            'records' => 'data.books', 'pagination' => ['kind' => 'single'], 'normalizer' => 'robinhood_v1',
            'record_source_as_of' => 'updated_at', 'exact_symbol' => true, 'coverage' => 'displayed_book_shares_snapshot_time',
        ],
        // Reviewed from the app-owned capability catalog, October 18, 2026.
        // These lists belong to the authorized Robinhood user, not the bound agentic account.
        'watchlists' => [
            'tool' => 'get_watchlists', 'reviewed_read_only' => true,
            'fingerprint' => 'b7238914b576828e632bdf7225bbc8c66b7ee1e391886405964d673ec9fa4fde',
            'records' => 'data.watchlists', 'pagination' => ['kind' => 'single'],
            'normalizer' => 'robinhood_v1', 'coverage' => 'authorized_user_watchlists',
        ],
        'watchlist_items' => [
            'tool' => 'get_watchlist_items', 'reviewed_read_only' => true,
            'fingerprint' => '08d364ccb828f8fcfd5eafc467e21bd62663ba04828504295cfd15ebbdfbaf6e',
            'filters' => ['list_id' => 'list_id'], 'required_filter' => 'list_id',
            'records' => 'data.items', 'pagination' => ['kind' => 'single'],
            'normalizer' => 'robinhood_v1', 'coverage' => 'authorized_user_watchlist_items',
        ],
        // Reviewed October 19, 2026 from the app-owned catalog's full metadata and one bounded owner-run read.
        // Market-wide (all names when no filter), up to 31 days, one row per company-quarter. Not account-scoped.
        'earnings_calendar' => [
            'tool' => 'get_earnings_calendar', 'reviewed_read_only' => true,
            // November 27 review: optional end_date/symbols inputs; response unchanged. Keep market-wide reads.
            'fingerprint' => '9e2902b7a081d23cfacecb1d775387b8bdcb6173008c2528a879661672ca76a0',
            'arguments' => ['days' => 31], 'filters' => ['start_date' => 'start_date'], 'required_filter' => 'start_date',
            'records' => 'data.results', 'pagination' => ['kind' => 'single'], 'normalizer' => 'robinhood_v1',
            'coverage' => 'market_wide_earnings_calendar_all_names_31_days',
            // The live 31-day calendar repeats about 4% of company-quarter-date events, often with differing estimates,
            // timing or confirmation. EarningsCalendar merges them conservatively instead of refusing the calendar.
            'repeated_records' => 'caller_merges',
        ],
        // Reviewed against the app-authorized catalog on October 16, 2026.
        'accounts' => [
            'tool' => 'get_accounts',
            'reviewed_read_only' => true,
            'fingerprint' => '1a14050735efd776b035877a0c22cf197e1c7eac124dedd1e38e9d5f34ed7ed8',
            'records' => 'data.accounts',
            'pagination' => ['kind' => 'single'],
            'normalizer' => 'robinhood_accounts_v1',
        ],
        // Reviewed October 25, 2026 against the stored catalog and a description-level tools/list. Read-only; only the
        // customer can change the setting in the Robinhood app.
        'trade_approval_setting' => [
            'tool' => 'get_trade_approval_setting', 'reviewed_read_only' => true,
            'fingerprint' => '918bc72431997fd2195c8366e60f63787c8e4541224b51a0ed92797cead50f56',
            'account_argument' => 'account_number', 'records' => 'data.setting', 'records_object' => true,
            'pagination' => ['kind' => 'single'], 'normalizer' => 'robinhood_v1', 'coverage' => 'account_setting',
        ],
        'portfolio' => [
            'tool' => 'get_portfolio', 'reviewed_read_only' => true,
            'fingerprint' => '46bd20cca280a145cea1687cb95b79ff9f7ea3820e1d78a7bba0464e0a69ebd7',
            'account_argument' => 'account_number', 'records' => 'data', 'records_object' => true,
            'pagination' => ['kind' => 'single'], 'normalizer' => 'robinhood_v1', 'coverage' => 'account_totals',
        ],
        'positions' => [
            'tool' => 'get_equity_positions', 'reviewed_read_only' => true,
            'fingerprint' => '7b3381a2d92853002df21fc02997bf410e003831bb2e2ae7857e2de57eade48c',
            'account_argument' => 'account_number', 'records' => 'data.positions',
            'pagination' => ['kind' => 'cursor', 'argument' => 'cursor', 'next' => 'data.next', 'missing_is_terminal' => true, 'empty_is_terminal' => true, 'broker_cursor' => true],
            'normalizer' => 'robinhood_v1', 'coverage' => 'equities',
        ],
        'orders' => [
            'tool' => 'get_equity_orders', 'reviewed_read_only' => true,
            'fingerprint' => 'f977b06ac06907e3eea1d978c7086ecb642ce9078468ac0d79c1a13b954ffbfa',
            'account_argument' => 'account_number', 'records' => 'data.orders',
            'filters' => ['order_id' => 'order_id', 'symbol' => 'symbol'],
            'pagination' => ['kind' => 'cursor', 'argument' => 'cursor', 'next' => 'data.next', 'missing_is_terminal' => true, 'empty_is_terminal' => true, 'broker_cursor' => true],
            'normalizer' => 'robinhood_v1', 'coverage' => 'equities',
        ],
        'instruments' => [
            'tool' => 'search', 'reviewed_read_only' => true,
            'fingerprint' => '17a087a859150e2b20f8a9a00239ba7cdd0fe276c9a516025209bdf8728dc10d',
            'arguments' => ['limit' => 20], 'filters' => ['symbol' => 'query'], 'required_filter' => 'symbol',
            'records' => 'data.results', 'pagination' => ['kind' => 'single'],
            'normalizer' => 'robinhood_v1', 'exact_symbol' => true, 'coverage' => 'equity_symbol_lookup',
        ],
        'quotes' => [
            'tool' => 'get_equity_quotes', 'reviewed_read_only' => true,
            // December 4 app-owned catalog review: required result symbol; quote fields/units unchanged.
            'fingerprint' => '15dbc30bf161ed361a3db4dda797e2e0ac08226e15ca8217b3faaf4eb24faf5d',
            'filters' => ['symbol' => 'symbols'], 'array_filters' => ['symbol'], 'required_filter' => 'symbol',
            'records' => 'data.results', 'pagination' => ['kind' => 'single'],
            'normalizer' => 'robinhood_v1', 'exact_symbol' => true, 'coverage' => 'equity_quotes',
            // The reviewed schema sets no array limit; this bound is local. Failed batches fall back to single reads.
            'max_batch_symbols' => 25,
        ],
    ],
];
