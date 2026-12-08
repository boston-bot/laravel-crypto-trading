<?php

declare(strict_types=1);

namespace App\Services\PaperTrading\Experiments;

use App\Support\Mcp\Decimal;

/** Independent cash/share conservation verification; failures roll back both books and their journal together. */
final class ForwardPaperAccounting
{
    public function verify(array $before, array $after, array $events): void
    {
        $cash = Decimal::from($before['cash']);
        $fees = Decimal::from($before['fees']);
        $income = Decimal::from($before['income']);
        $realized = Decimal::from($before['realized_net']);
        $closed = $before['closed_trades'];
        $quantities = array_map(fn ($p) => Decimal::from($p['quantity']), $before['positions']);
        foreach ($events as $event) {
            if ($event['kind'] === 'dividend_payment') {
                $cash = $cash->plus(Decimal::from($event['amount']));
                $income = $income->plus(Decimal::from($event['amount']));
            } elseif ($event['kind'] === 'trade_closed') {
                $net = Decimal::from($event['position']['sold_net'])->minus(Decimal::from($event['position']['buy_cost']));
                if ($net->compareTo(Decimal::from($event['net'])) !== 0) {
                    throw new \LogicException('Closed-trade P&L conservation failed.');
                }
                $realized = $realized->plus($net);
                $closed++;
            } elseif ($event['kind'] === 'split') {
                if (($quantities[$event['symbol']] ?? Decimal::from('0'))->compareTo(Decimal::from($event['quantity_before'])) !== 0) {
                    throw new \LogicException('Split quantity conservation failed.');
                }
                $quantities[$event['symbol']] = Decimal::from($event['quantity_after']);
            } elseif ($event['kind'] === 'fill') {
                $q = Decimal::from($event['quantity']);
                $amount = $q->multipliedBy(Decimal::from($event['price']));
                $fee = Decimal::from($event['fee']);
                $buy = $event['side'] === 'BUY';
                $cash = ($buy ? $cash->minus($amount) : $cash->plus($amount))->minus($fee);
                $old = $quantities[$event['symbol']] ?? Decimal::from('0');
                $quantities[$event['symbol']] = $buy ? $old->plus($q) : $old->minus($q);
                $fees = $fees->plus($fee);
            }
        }
        if ($cash->compareTo(Decimal::from('0')) < 0 || $cash->compareTo(Decimal::from($after['cash'])) !== 0 || $fees->compareTo(Decimal::from($after['fees'])) !== 0) {
            throw new \LogicException('Paper cash/fee conservation failed.');
        }
        if ($income->compareTo(Decimal::from($after['income'])) !== 0 || $realized->compareTo(Decimal::from($after['realized_net'])) !== 0 || $closed !== $after['closed_trades']) {
            throw new \LogicException('Income/trade accounting conservation failed.');
        }
        foreach (array_unique([...array_keys($quantities), ...array_keys($after['positions'])]) as $symbol) {
            $q = $quantities[$symbol] ?? Decimal::from('0');
            if ($q->compareTo(Decimal::from('0')) < 0 || $q->compareTo(Decimal::from($after['positions'][$symbol]['quantity'] ?? '0')) !== 0) {
                throw new \LogicException('Paper share conservation failed.');
            }
        }
    }
}
