<?php

namespace Tests\Support;

use App\Services\PaperTrading\TradingCosts;
use Carbon\CarbonImmutable;

final class ForwardPaperFixture
{
    public static function policy(array $changes = []): array
    {
        return array_replace(['sleeve_capital' => '500', 'max_order_notional' => '25', 'risk_per_trade_pct' => '0.25', 'max_position_pct' => '10',
            'max_open_positions' => 12, 'daily_loss_pause_pct' => '2', 'max_orders_per_session' => 4, 'order_type' => 'market', 'allow_fractional' => true,
            'slippage_bps' => '10', 'limit_offset_bps' => '5', 'quote_max_age_seconds' => 20, 'require_broker_approval' => false, 'cost_schedule' => TradingCosts::reviewed()], $changes);
    }

    public static function frame(string $at = '2026-10-19T13:45:00Z', array $quote = [], array $profile = [], array $symbols = ['DEMO']): array
    {
        $time = CarbonImmutable::parse($at);
        $date = $time->toDateString();
        $frame = ['at' => $time->toISOString(), 'session' => ['date' => $date, 'status' => $time->format('H:i') >= '20:00' ? 'after_close' : 'regular',
            'opens_at' => $date.'T13:30:00Z', 'closes_at' => $date.'T20:00:00Z'], 'nominees' => $symbols, 'selected' => $symbols, 'symbols' => [], 'gap' => false];
        foreach ($symbols as $symbol) {
            $frame['symbols'][$symbol] = ['quote' => array_replace(['bid' => '100.10', 'ask' => '100.20', 'bid_size' => '100', 'ask_size' => '100',
                'fractional' => true, 'source_at' => $at, 'liquidity_key' => $symbol.':'.$at], $quote),
                'profile' => array_replace_recursive(['status' => 'complete', 'session_date' => '2026-10-16', 'setup' => 'pullback',
                    'market' => ['symbol' => 'SPY', 'filter' => 'on', 'return' => '-0.10'], 'indicators' => ['atr' => '5', 'close' => '101', 'sma_fast' => '99', 'return' => '0.30'],
                    'levels' => ['trigger' => '100', 'max_entry' => '102.50'], 'earnings' => ['status' => 'pass'], 'entry_blockers' => [],
                    'checks' => array_fill_keys(['uptrend', 'relative_strength', 'volatility', 'near_ema', 'above_fast_sma'], true)], $profile),
                'eligibility' => ['status' => 'eligible'], 'entry_earnings' => ['status' => 'pass'], 'exit_earnings' => ['status' => 'pass'],
                'actions_complete' => true, 'actions' => [], 'action_start' => '2026-10-01', 'action_end' => $date,
                'sessions_held' => 0, 'cooldown_sessions' => null];
        }

        return $frame;
    }
}
