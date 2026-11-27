<?php

declare(strict_types=1);

namespace App\Services\PaperTrading\Experiments;

use App\Services\PaperTrading\PaperCorporateActions;
use App\Support\Mcp\Decimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** Paper-book entitlements and exact split accounting; supported-event policy is shared with the main simulator. */
final class ForwardPaperActions
{
    public function apply(array $b, string $symbol, array $d, array $frame): array
    {
        $events = [];
        if (! ($d['actions_complete'] ?? false)) {
            return [$b, $events];
        }
        $present = [];
        foreach ($d['actions'] as $event) {
            $key = $symbol.':'.$event['id'];
            $present[] = $key;
            $hash = PaperCorporateActions::fingerprint($event);
            $prior = $b['actions'][$key] ?? null;
            if ($prior !== null && $prior['fingerprint'] !== $hash) {
                $b['action_blocks'][$symbol] = 'corporate_action_terms_changed';
                $b['accounting_blocked'] = 'corporate_action_terms_changed';

                continue;
            }
            if (! PaperCorporateActions::supported($event)) {
                if (! PaperCorporateActions::unexposed($event, isset($b['positions'][$symbol]) ? CarbonImmutable::parse($b['positions'][$symbol]['entry_at']) : null, CarbonImmutable::parse($frame['at']))) {
                    $b['action_blocks'][$symbol] = 'unsupported_corporate_action';
                }

                continue;
            }
            $ex = $event['dates']['ex_date'];
            $today = $frame['session']['date'];
            if ($ex > $today) {
                continue;
            }
            if ($prior === null) {
                $pos = $b['positions'][$symbol] ?? null;
                $held = $pos !== null && $pos['entry_date'] < $ex;
                $prior = ['symbol' => $symbol, 'fingerprint' => $hash, 'event' => $event, 'paid' => true, 'amount' => '0'];
                if ($held) {
                    if (isset($b['pending'][$symbol])) {
                        $events[] = ['kind' => 'order_cancelled', 'symbol' => $symbol, 'order' => $b['pending'][$symbol], 'reason' => 'corporate_action'];
                        unset($b['pending'][$symbol]);
                    }
                    try {
                        if ($event['type'] === 'cash_dividends') {
                            $rate = Decimal::from($event['rates']['rate']);
                            if ($rate->compareTo(Decimal::from('0')) <= 0) {
                                throw new \InvalidArgumentException('Nonpositive dividend.');
                            }
                            $prior['amount'] = (string) Decimal::from($pos['quantity'])->multipliedBy($rate)->rounded(18, RoundingMode::UNNECESSARY);
                            $prior['paid'] = false;
                            $events[] = ['kind' => 'dividend_entitlement', 'symbol' => $symbol, 'event_id' => $event['id'], 'quantity' => $pos['quantity'], 'amount' => $prior['amount']];
                        } else {
                            $new = Decimal::from($event['rates']['new_rate']);
                            $old = Decimal::from($event['rates']['old_rate']);
                            $adjusted = $pos;
                            foreach (['quantity', 'entry_quantity'] as $field) {
                                $adjusted[$field] = (string) Decimal::from($pos[$field])->multipliedBy($new)->dividedBy($old, 6, RoundingMode::UNNECESSARY);
                            }
                            foreach (['entry_price', 'entry_atr', 'initial_stop', 'trailing_stop'] as $field) {
                                $adjusted[$field] = (string) Decimal::from($pos[$field])->multipliedBy($old)->dividedBy($new, 18, RoundingMode::UNNECESSARY);
                            }
                            $b['positions'][$symbol] = $adjusted;
                            $events[] = ['kind' => 'split', 'symbol' => $symbol, 'event_id' => $event['id'], 'quantity_before' => $pos['quantity'], 'quantity_after' => $adjusted['quantity']];
                        }
                    } catch (\Throwable) {
                        $b['action_blocks'][$symbol] = 'action_precision_or_terms_require_review';

                        continue;
                    }
                }
                $b['actions'][$key] = $prior;
            }
            if (! $prior['paid'] && $event['dates']['payable_date'] <= $today) {
                $b['cash'] = (string) Decimal::from($b['cash'])->plus(Decimal::from($prior['amount']));
                $b['income'] = (string) Decimal::from($b['income'])->plus(Decimal::from($prior['amount']));
                $b['actions'][$key]['paid'] = true;
                $events[] = ['kind' => 'dividend_payment', 'symbol' => $symbol, 'event_id' => $event['id'], 'amount' => $prior['amount']];
            }
        }
        foreach ($b['actions'] as $key => $action) {
            if ($action['symbol'] === $symbol && ! in_array($key, $present, true) &&
                ($action['event']['dates']['process_date'] ?? '') >= $d['action_start'] && ($action['event']['dates']['process_date'] ?? '9999') <= $d['action_end']) {
                $b['action_blocks'][$symbol] = 'corporate_action_history_missing';
                $b['accounting_blocked'] = 'corporate_action_history_missing';
            }
        }

        return [$b, $events];
    }
}
