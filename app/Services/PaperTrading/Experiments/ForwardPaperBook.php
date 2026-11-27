<?php

declare(strict_types=1);

namespace App\Services\PaperTrading\Experiments;

use App\Services\Broker\Agentic\RobinhoodOrderContract;
use App\Services\PaperTrading\PaperFillPrice;
use App\Services\PaperTrading\PortfolioEntryLimits;
use App\Services\PaperTrading\RiskSizer;
use App\Services\PaperTrading\SignalOrderPrice;
use App\Services\PaperTrading\SignalRules;
use App\Services\PaperTrading\TradingCosts;
use App\Support\Mcp\Decimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** Independent paper accounting/orchestration over shared production rules, sizing, bounds and costs. No broker gateway. */
final class ForwardPaperBook
{
    public const VERSION = 'forward_paper_book_v1';

    public function __construct(private SignalRules $rules, private RiskSizer $sizer, private TradingCosts $costs, private ForwardPaperActions $actions) {}

    public static function initial(string $cash): array
    {
        return ['cash' => $cash, 'positions' => [], 'pending' => [], 'exited' => [], 'liquidity' => [], 'actions' => [], 'action_blocks' => [],
            'seq' => 0, 'session' => null, 'last_at' => null, 'last_submission_slot' => null, 'peak' => $cash, 'drawdown_pct' => '0',
            'last_equity' => $cash, 'realized_net' => '0', 'fees' => '0', 'income' => '0', 'closed_trades' => 0, 'weak_market_closed_trades' => 0,
            'wins' => 0, 'gaps' => 0, 'accounting_blocked' => null, 'marked_samples' => 0, 'exposed_samples' => 0, 'missing_samples' => 0, 'fills_count' => 0];
    }

    public function advance(array $book, array $frame, array $p, array $s, bool $candidate): array
    {
        $before = $book;
        $events = [];
        $at = CarbonImmutable::parse($frame['at']);
        if ($book['last_at'] !== null && $at->lte(CarbonImmutable::parse($book['last_at']))) {
            throw new \InvalidArgumentException('Forward observations must advance the processing clock.');
        }
        if (($frame['gap'] ?? false) === true) {
            $book['gaps']++;
            $events[] = ['kind' => 'gap', 'from' => $book['last_at'], 'until' => $frame['at']];
        }
        $session = $frame['session'];
        if (! in_array($session['status'], ['regular', 'after_close'], true)) {
            return ['state' => $book, 'events' => $events, 'reasons' => ['session' => 'outside_verified_session']];
        }
        $date = $session['date'];
        $newDay = ($book['session']['date'] ?? null) !== $date;
        if ($newDay) {
            foreach ($book['pending'] as $symbol => $order) {
                $events[] = ['kind' => 'order_expired', 'symbol' => $symbol, 'order' => $order];
            }
            $book['pending'] = [];
            if ($book['session'] !== null && ! $book['session']['closed']) {
                $events[] = ['kind' => 'session_closed', 'session' => $book['session'],
                    'closing_equity' => $book['session']['terminal_mark']['equity'] ?? null,
                    'closing_as_of' => $book['session']['terminal_mark']['as_of'] ?? null,
                    'reason' => $book['session']['terminal_mark'] === null ? 'no_verified_closing_observation' : 'final_regular_minute_reference'];
            }
            $book['session'] = ['date' => $date, 'opening_equity' => null, 'claims' => 0, 'loss_paused' => false, 'closed' => false,
                'opens_at' => $session['opens_at'], 'closes_at' => $session['closes_at'], 'observed_slots' => [], 'missing_marks' => 0,
                'required_symbols' => [], 'observed_symbols' => [], 'marked_slots' => [], 'entry_data_incomplete' => false, 'gaps' => 0, 'terminal_mark' => null];
        }
        if (($frame['gap'] ?? false) === true) {
            $book['session']['gaps']++;
        }
        foreach ($frame['symbols'] as $symbol => $data) {
            [$book, $actionEvents] = $this->actions->apply($book, $symbol, $data, $frame);
            $events = [...$events, ...$actionEvents];
            if (isset($book['positions'][$symbol]) && ! isset($book['action_blocks'][$symbol])) {
                $pos = &$book['positions'][$symbol];
                $profile = $data['profile'];
                if ($profile !== null && $pos['last_profile_session'] !== $profile['session_date']) {
                    $atr = Decimal::from($pos['entry_atr']);
                    foreach ($data['completed_closes'] ?? [[$profile['session_date'], $profile['indicators']['close']]] as [$date, $closing]) {
                        if ($date < $pos['entry_date'] || $date <= $pos['last_profile_session']) {
                            continue;
                        }
                        $close = Decimal::from($closing);
                        $trail = $close->minus($atr->multipliedBy(Decimal::from($p['trailing_stop_atr'])));
                        if ($trail->compareTo(Decimal::from($pos['trailing_stop'])) > 0) {
                            $pos['trailing_stop'] = (string) $trail;
                        }
                        $pos['progressed'] = $pos['progressed'] || $close->compareTo(Decimal::from($pos['entry_price'])->plus($atr)) >= 0;
                    }
                    $pos['last_profile_session'] = $profile['session_date'];
                }
                $pos['sessions_held'] = $data['sessions_held'] ?? null;
                unset($pos);
            }
        }
        $equity = $this->equity($book, $frame);
        if ($session['status'] === 'regular' && CarbonImmutable::parse($session['opens_at'])->addMinute()->gt($at) && $book['session']['claims'] === 0 &&
            $book['session']['opening_equity'] === null && $equity !== null) {
            $book['session']['opening_equity'] = (string) $equity;
        }
        $this->loss($book, $equity, $s);
        $regular = $session['status'] === 'regular';
        $admissible = $regular && $at->lt(CarbonImmutable::parse($session['closes_at'])->subMinutes(5)) && TradingCosts::valid($s['cost_schedule'], $at);
        $slot = (string) intdiv($at->getTimestamp(), 300);
        if ($regular) {
            $book['session']['observed_slots'][$slot] = true;
            if ($admissible && $at->gte(CarbonImmutable::parse($session['opens_at'])->addMinutes($p['entry_delay_minutes']))) {
                $book['session']['entry_data_incomplete'] = $book['session']['entry_data_incomplete'] || ($frame['membership_fresh'] ?? true) !== true || ($frame['entry_pause_reason'] ?? null) !== null;
                $book['session']['required_symbols'][$slot] = array_values(array_unique([...($book['session']['required_symbols'][$slot] ?? []), ...$frame['nominees']]));
                foreach ($frame['selected'] as $observedSymbol) {
                    $d = $frame['symbols'][$observedSymbol] ?? null;
                    if ($d && ($d['market_observed'] ?? $d['quote'] !== null) && $d['eligibility']['status'] !== 'unavailable' &&
                        ($d['eligibility']['status'] === 'ineligible' || ($d['profile'] !== null && $d['entry_earnings']['status'] !== 'unavailable'))) {
                        $book['session']['observed_symbols'][$slot][$observedSymbol] = true;
                    }
                }
            }
        }
        // Existing market remainders get only later fresh book liquidity, never a replayed acceptance quote.
        foreach (array_keys($book['pending']) as $symbol) {
            if (! $admissible) {
                continue;
            }
            if ($book['pending'][$symbol]['side'] === 'BUY' && $this->entryReason($book, $symbol, $frame, $p, $s, $candidate, true) !== null) {
                $events[] = ['kind' => 'order_cancelled', 'symbol' => $symbol, 'order' => $book['pending'][$symbol], 'reason' => 'entry_recheck_failed'];
                unset($book['pending'][$symbol]);

                continue;
            }
            $this->fill($book, $symbol, $frame, $p, $s, $candidate, $events);
        }
        // Held symbols always precede new nominees. Membership never suppresses a held exit.
        $symbols = array_unique([...array_keys($book['positions']), ...$frame['selected']]);
        $reasons = [];
        foreach ($symbols as $symbol) {
            $data = $frame['symbols'][$symbol] ?? null;
            $q = $data['quote'] ?? null;
            $pos = $book['positions'][$symbol] ?? null;
            $reason = ! $admissible ? 'outside_verified_submission_session' : null;
            $signal = null;
            if ($regular && $pos !== null) {
                if ($q === null || isset($book['action_blocks'][$symbol])) {
                    $reason = 'held_quote_or_actions_unverified';
                } else {
                    $signal = $this->rules->exit($q['bid'], $pos, $data['profile'], $data['exit_earnings'], $p);
                    if ($signal['side'] === 'SELL') {
                        $book['positions'][$symbol]['latched_exit_signal_id'] ??= 'paper-exit:'.$symbol.':'.$frame['at'];
                    }
                    $reason = $signal['side'] === 'SELL' ? ($admissible ? null : 'outside_verified_submission_session') : $signal['reason'];
                }
            } elseif ($reason === null) {
                $reason = $this->entryReason($book, $symbol, $frame, $p, $s, $candidate);
                if ($reason === null) {
                    $signal = $this->rules->entry($data['profile'], $q['ask'], $p);
                    $reason = $signal['side'] === 'BUY' ? null : $signal['reason'];
                }
            }
            if ($reason === null && $signal !== null) {
                $side = $signal['side'];
                if ($side === 'SELL' && isset($book['pending'][$symbol]) && $book['pending'][$symbol]['side'] === 'BUY') {
                    $events[] = ['kind' => 'order_cancelled', 'symbol' => $symbol, 'order' => $book['pending'][$symbol], 'reason' => 'exit_priority'];
                    unset($book['pending'][$symbol]);
                }
                if (isset($book['pending'][$symbol])) {
                    $reason = 'open_order_exists';
                } elseif ($book['last_submission_slot'] === $slot) {
                    $reason = 'one_claim_per_five_minute_slot';
                } else {
                    $scale = SignalOrderPrice::scale($s['order_type'], $s, $q);
                    $bound = SignalOrderPrice::bound($s['order_type'], $side, $q, $side === 'BUY' ? $data['profile']['levels']['max_entry'] : null, $s);
                    if ($side === 'BUY') {
                        $size = $this->size($book, $symbol, $frame, $p, $s, $candidate, $bound, $scale);
                        $quantity = $size['quantity'];
                    } else {
                        $quantity = (string) Decimal::from($pos['quantity'])->rounded($scale, RoundingMode::DOWN);
                    }
                    if (Decimal::from($quantity)->compareTo(Decimal::from('0')) <= 0) {
                        $reason = 'no_admissible_size';
                    } elseif ($scale > 0 && Decimal::from($quantity)->multipliedBy(Decimal::from($q[$side === 'BUY' ? 'ask' : 'bid']))->compareTo(Decimal::from(RobinhoodOrderContract::FRACTIONAL_MIN_NOTIONAL)) < 0) {
                        $reason = 'below_fractional_minimum_order_value';
                    } else {
                        $book['pending'][$symbol] = ['id' => ++$book['seq'], 'side' => $side, 'quantity' => $quantity, 'filled_quantity' => '0', 'bound' => (string) $bound,
                            'atr' => $side === 'BUY' ? $data['profile']['indicators']['atr'] : $pos['entry_atr'], 'reason' => $signal['reason'],
                            'accepted_at' => $frame['at'], 'last_liquidity' => null, 'scale' => $scale];
                        $book['pending'][$symbol]['last_book_source'] = null;
                        $book['session']['claims']++;
                        $book['last_submission_slot'] = $slot;
                        if ($side === 'SELL') {
                            $book['positions'][$symbol]['latched_exit_signal_id'] ??= $book['pending'][$symbol]['id'];
                        }
                        $events[] = ['kind' => 'order_accepted', 'symbol' => $symbol, 'order' => $book['pending'][$symbol]];
                        $this->fill($book, $symbol, $frame, $p, $s, $candidate, $events);
                        $this->loss($book, $this->equity($book, $frame), $s);
                    }
                }
            }
            $reasons[$symbol] = $reason ?? ($signal['reason'] ?? 'no_signal');
        }
        $equity = $this->equity($book, $frame);
        if ($equity !== null) {
            $book['marked_samples']++;
            $book['exposed_samples'] += $book['positions'] === [] ? 0 : 1;
            if ($regular) {
                $book['session']['marked_slots'][$slot] = true;
            }
            if ($equity->compareTo(Decimal::from($book['peak'])) > 0) {
                $book['peak'] = (string) $equity;
            }
            $dd = Decimal::from($book['peak'])->minus($equity)->multipliedBy(Decimal::from('100'))->dividedBy(Decimal::from($book['peak']), 8);
            if ($dd->compareTo(Decimal::from($book['drawdown_pct'])) > 0) {
                $book['drawdown_pct'] = (string) $dd;
            }
        } else {
            $book['missing_samples']++;
            $book['session']['missing_marks']++;
        }
        if ($regular && $at->gte(CarbonImmutable::parse($session['closes_at'])->subMinute()) && $equity !== null) {
            $book['session']['terminal_mark'] = ['equity' => (string) $equity, 'as_of' => $frame['at']];
        }
        if ($session['status'] === 'after_close' && ! $book['session']['closed']) {
            foreach ($book['pending'] as $symbol => $order) {
                $events[] = ['kind' => 'order_expired', 'symbol' => $symbol, 'order' => $order];
            }
            $book['pending'] = [];
            $book['session']['closed'] = true;
            $events[] = ['kind' => 'session_closed', 'session' => $book['session'], 'closing_equity' => $book['session']['terminal_mark']['equity'] ?? null,
                'closing_as_of' => $book['session']['terminal_mark']['as_of'] ?? null];
        }
        $book['last_equity'] = $equity === null ? null : (string) $equity;
        $book['last_at'] = $frame['at'];
        app(ForwardPaperAccounting::class)->verify($before, $book, $events);

        return ['state' => $book, 'events' => $events, 'reasons' => $reasons];
    }

    private function entryReason(array $b, string $symbol, array $f, array $p, array $s, bool $candidate, bool $recheck = false): ?string
    {
        $d = $f['symbols'][$symbol] ?? null;
        if (! $d || ! in_array($symbol, $f['nominees'], true)) {
            return 'not_current_nominee';
        }
        if ($d['quote'] === null || isset($b['action_blocks'][$symbol]) || ! ($d['actions_complete'] ?? false)) {
            return 'quote_or_actions_unavailable';
        }
        if ($d['eligibility']['status'] !== 'eligible') {
            return 'eligibility_'.$d['eligibility']['status'];
        }
        if ($d['profile'] === null || $d['entry_earnings']['status'] !== 'pass') {
            return 'profile_or_earnings_unavailable';
        }
        if (CarbonImmutable::parse($f['at'])->lt(CarbonImmutable::parse($f['session']['opens_at'])->addMinutes($p['entry_delay_minutes']))) {
            return 'opening_entry_delay';
        }
        if (isset($b['exited'][$symbol]) && (($d['cooldown_sessions'] ?? null) === null || $d['cooldown_sessions'] < $p['cooldown_sessions'])) {
            return 'reentry_cooldown';
        }
        if (RegimeRelativeStrength::admission($d['profile'], $candidate ? $p + ['entry_variant' => RegimeRelativeStrength::ID] : $p)['blocked']) {
            return 'market_filter_off';
        }
        if (Decimal::from($d['quote']['ask'])->compareTo(Decimal::from($d['profile']['levels']['max_entry'] ?? '0')) > 0) {
            return 'market_price_guard_failed';
        }
        $entry = $this->rules->entry($d['profile'], $d['quote']['ask'], $p);
        if ($entry['side'] !== 'BUY') {
            return $entry['reason'];
        }
        if (! $recheck && $b['session']['claims'] >= $s['max_orders_per_session']) {
            return 'session_order_limit';
        }
        $equity = $this->equity($b, $f);
        $occupied = array_unique([...array_keys($b['positions']), ...array_keys($b['pending'])]);
        $limit = PortfolioEntryLimits::reason($equity === null ? null : (string) $equity, $b['session']['opening_equity'],
            count($occupied) - ($recheck && in_array($symbol, $occupied, true) ? 1 : 0), $s);

        return $b['session']['loss_paused'] ? 'daily_loss_pause' : $limit;
    }

    private function size(array $b, string $symbol, array $f, array $p, array $s, bool $candidate, Decimal $bound, int $scale): array
    {
        $equity = $this->equity($b, $f);
        if ($equity === null) {
            return ['quantity' => '0'];
        }
        $cash = Decimal::from($b['cash']);
        foreach ($b['pending'] as $other => $order) {
            if ($other !== $symbol && $order['side'] === 'BUY') {
                $remaining = Decimal::from($order['quantity'])->minus(Decimal::from($order['filled_quantity']));
                $cash = $cash->minus($remaining->multipliedBy(Decimal::from($order['bound'])))->minus($this->costs->buyReserve($s['cost_schedule'], $remaining));
            }
        }
        $sleeve = Decimal::from($s['sleeve_capital']);
        $exposure = $equity->minus(Decimal::from($b['cash']))->minus($this->receivable($b));
        // Include already-filled own quantity in the total-order recheck; compare remaining allowance in fill().
        $own = isset($b['positions'][$symbol]) ? Decimal::from($b['positions'][$symbol]['quantity'])->multipliedBy(Decimal::from($f['symbols'][$symbol]['quote']['bid'])) : Decimal::from('0');
        $cap = $sleeve->minus($exposure)->plus($own);
        if ($cap->compareTo(Decimal::from($s['max_order_notional'])) > 0) {
            $cap = Decimal::from($s['max_order_notional']);
        }
        $settings = RegimeRelativeStrength::sizingSettings($f['symbols'][$symbol]['profile'], $candidate ? $p + ['entry_variant' => RegimeRelativeStrength::ID] : $p, $s);
        $stop = $bound->minus(Decimal::from($f['symbols'][$symbol]['profile']['indicators']['atr'])->multipliedBy(Decimal::from($p['initial_stop_atr'])));

        return $this->sizer->calculate($equity->compareTo($sleeve) > 0 ? $sleeve : $equity, $cash->plus($own), $bound, $stop, $settings, $cap, $scale);
    }

    private function fill(array &$b, string $symbol, array $f, array $p, array $s, bool $candidate, array &$events): void
    {
        $order = $b['pending'][$symbol];
        $d = $f['symbols'][$symbol] ?? null;
        $q = $d['quote'] ?? null;
        if ($q === null || isset($b['action_blocks'][$symbol]) || $order['last_liquidity'] === $q['liquidity_key']) {
            return;
        }
        if (($order['last_book_source'] ?? null) !== null && CarbonImmutable::parse($q['source_at'] ?? $f['at'])->lte(CarbonImmutable::parse($order['last_book_source']))) {
            return;
        }
        $buy = $order['side'] === 'BUY';
        $b['pending'][$symbol]['last_liquidity'] = $q['liquidity_key'];
        $b['pending'][$symbol]['last_book_source'] = $q['source_at'] ?? $f['at'];
        $price = PaperFillPrice::calculate($order['side'], $q[$buy ? 'ask' : 'bid'], $s['slippage_bps']);
        if ($buy && $price->compareTo(Decimal::from($order['bound'])) > 0) {
            return;
        }
        $remaining = Decimal::from($order['quantity'])->minus(Decimal::from($order['filled_quantity']));
        $used = $b['liquidity'][$symbol] ?? ['key' => null, 'BUY' => '0', 'SELL' => '0'];
        if ($used['key'] !== $q['liquidity_key']) {
            $used = ['key' => $q['liquidity_key'], 'BUY' => '0', 'SELL' => '0'];
        }
        $available = Decimal::from($q[$buy ? 'ask_size' : 'bid_size'])->minus(Decimal::from($used[$order['side']]));
        $quantity = $available->compareTo($remaining) < 0 ? $available : $remaining;
        $scale = SignalOrderPrice::scale($s['order_type'], $s, $q);
        $quantity = $quantity->rounded(min($scale, $order['scale']), RoundingMode::DOWN);
        $riskReduced = false;
        if ($buy) {
            $size = $this->size($b, $symbol, $f, $p, $s, $candidate, Decimal::from($order['bound']), $scale);
            $allowance = Decimal::from($size['quantity'])->minus(Decimal::from($order['filled_quantity']));
            if ($allowance->compareTo($quantity) < 0) {
                $quantity = $allowance;
            }
            $riskReduced = $allowance->compareTo($remaining) < 0;
        }
        if ($quantity->compareTo(Decimal::from('0')) <= 0) {
            if ($riskReduced) {
                $events[] = ['kind' => 'order_cancelled', 'symbol' => $symbol, 'order' => $order, 'reason' => 'current_risk_size_reduced'];
                unset($b['pending'][$symbol]);
            }

            return;
        }
        $fee = $this->costs->fee($s['cost_schedule'], $order['side'], $quantity, $price);
        $amount = $quantity->multipliedBy($price);
        if ($buy && $amount->plus($fee)->compareTo(Decimal::from($b['cash'])) > 0) {
            return;
        }
        $used[$order['side']] = (string) Decimal::from($used[$order['side']])->plus($quantity);
        $b['liquidity'][$symbol] = $used;
        if ($buy) {
            $pos = $b['positions'][$symbol] ?? ['quantity' => '0', 'buy_cost' => '0', 'sold_net' => '0', 'entry_quantity' => '0', 'entry_price' => '0',
                'entry_at' => $f['at'], 'entry_date' => $f['session']['date'], 'entry_atr' => $order['atr'], 'setup' => $d['profile']['setup'],
                'entry_regime' => $d['profile']['market']['filter'],
                'progressed' => false, 'sessions_held' => 0, 'latched_exit_signal_id' => null, 'last_profile_session' => $d['profile']['session_date']];
            $old = Decimal::from($pos['quantity']);
            $pos['quantity'] = (string) $old->plus($quantity);
            $pos['entry_quantity'] = (string) Decimal::from($pos['entry_quantity'])->plus($quantity);
            $pos['entry_price'] = (string) Decimal::from($pos['entry_price'])->multipliedBy($old)->plus($amount)->dividedBy(Decimal::from($pos['quantity']), 18);
            $pos['buy_cost'] = (string) Decimal::from($pos['buy_cost'])->plus($amount)->plus($fee);
            $stop = Decimal::from($pos['entry_price'])->minus(Decimal::from($pos['entry_atr'])->multipliedBy(Decimal::from($p['initial_stop_atr'])));
            $pos['initial_stop'] = (string) $stop;
            $pos['trailing_stop'] = isset($pos['trailing_stop']) && Decimal::from($pos['trailing_stop'])->compareTo($stop) > 0 ? $pos['trailing_stop'] : (string) $stop;
            $b['positions'][$symbol] = $pos;
            $b['cash'] = (string) Decimal::from($b['cash'])->minus($amount)->minus($fee);
        } else {
            $pos = &$b['positions'][$symbol];
            $pos['quantity'] = (string) Decimal::from($pos['quantity'])->minus($quantity);
            $pos['sold_net'] = (string) Decimal::from($pos['sold_net'])->plus($amount)->minus($fee);
            $b['cash'] = (string) Decimal::from($b['cash'])->plus($amount)->minus($fee);
            if (Decimal::from($pos['quantity'])->compareTo(Decimal::from('0')) === 0) {
                $net = Decimal::from($pos['sold_net'])->minus(Decimal::from($pos['buy_cost']));
                $b['realized_net'] = (string) Decimal::from($b['realized_net'])->plus($net);
                $b['closed_trades']++;
                $b['weak_market_closed_trades'] += $pos['entry_regime'] === 'off' ? 1 : 0;
                $b['wins'] += $net->compareTo(Decimal::from('0')) > 0 ? 1 : 0;
                $events[] = ['kind' => 'trade_closed', 'symbol' => $symbol, 'net' => (string) $net, 'position' => $pos, 'reason' => $order['reason']];
                $b['exited'][$symbol] = $f['at'];
                unset($b['positions'][$symbol]);
            }
            unset($pos);
        }
        $b['fees'] = (string) Decimal::from($b['fees'])->plus($fee);
        $b['fills_count']++;
        $b['pending'][$symbol]['filled_quantity'] = (string) Decimal::from($order['filled_quantity'])->plus($quantity);
        $events[] = ['kind' => 'fill', 'order_id' => $order['id'], 'symbol' => $symbol, 'side' => $order['side'], 'quantity' => (string) $quantity,
            'price' => (string) $price, 'fee' => (string) $fee, 'liquidity_key' => $q['liquidity_key'], 'at' => $f['at'], 'reason' => $order['reason']];
        if (Decimal::from($b['pending'][$symbol]['filled_quantity'])->compareTo(Decimal::from($order['quantity'])) === 0) {
            unset($b['pending'][$symbol]);
        } elseif ($riskReduced) {
            $events[] = ['kind' => 'order_cancelled', 'symbol' => $symbol, 'order' => $b['pending'][$symbol], 'reason' => 'current_risk_size_reduced'];
            unset($b['pending'][$symbol]);
        }
    }

    public function equity(array $b, array $f): ?Decimal
    {
        if ($b['accounting_blocked'] !== null) {
            return null;
        }
        $value = Decimal::from($b['cash'])->plus($this->receivable($b));
        foreach ($b['positions'] as $symbol => $pos) {
            $q = $f['symbols'][$symbol]['quote'] ?? null;
            if ($q === null || isset($b['action_blocks'][$symbol])) {
                return null;
            }
            $value = $value->plus(Decimal::from($pos['quantity'])->multipliedBy(Decimal::from($q['bid'])));
        }

        return $value;
    }

    private function receivable(array $b): Decimal
    {
        $amount = Decimal::from('0');
        foreach ($b['actions'] as $action) {
            if (($action['paid'] ?? true) === false) {
                $amount = $amount->plus(Decimal::from($action['amount']));
            }
        }

        return $amount;
    }

    private function loss(array &$b, ?Decimal $equity, array $s): void
    {
        if ($equity !== null && $b['session']['opening_equity'] !== null && PortfolioEntryLimits::reason((string) $equity, $b['session']['opening_equity'], 0, $s) === 'daily_loss_pause') {
            $b['session']['loss_paused'] = true;
        }
    }
}
