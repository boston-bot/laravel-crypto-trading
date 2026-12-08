<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Models\User;
use App\Support\Mcp\Decimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RuntimeException;

/** Isolated synthetic execution/accounting adapter. No strategy, market-data or broker dependency. */
final class FixturePaper
{
    public function create(User $actor, string $request, CarbonImmutable $at): int
    {
        $this->authorize($actor, true);
        $this->uuid($request);
        $this->time($at);
        $policy = json_encode(FixturePaperPolicy::make(), JSON_THROW_ON_ERROR);

        return DB::transaction(function () use ($actor, $request, $at, $policy): int {
            DB::table('pm_paper_accounts')->insertOrIgnore(['user_id' => $actor->id, 'request_id' => $request,
                'policy' => $policy, 'policy_hash' => hash('sha256', $policy), 'created_at' => $this->sql(CarbonImmutable::now('UTC'))]);
            $a = DB::table('pm_paper_accounts')->where('user_id', $actor->id)->where('request_id', $request)->lockForUpdate()->first();
            $this->need($a->policy === $policy, 'ACCOUNT_REQUEST_POLICY_CONFLICT');
            if (! DB::table('pm_paper_journals')->where('account_id', $a->id)->exists()) {
                $cash = json_decode($policy, true)['starting_cash'];
                $this->journal($a, 'opening', 'opening', $at, ['mode' => 'synthetic_fixture_only'], ['cash' => $cash, 'capital' => FixturePaperState::sub('0', $cash)]);
            }

            return $a->id;
        });
    }

    public function reserve(User $actor, int $account, string $request, string $scenario, string $side, string $intent, mixed $quantity, mixed $limit, CarbonImmutable $at): array
    {
        $this->authorize($actor, true);
        $this->uuid($request);
        $definition = FixturePaperPolicy::scenario($scenario);
        $q = FixturePaperPolicy::amount($quantity);
        $p = FixturePaperPolicy::amount($limit);
        $this->need(in_array($side, ['yes', 'no'], true) && in_array($intent, ['open', 'close'], true), 'INVALID_ORDER_SIDE');
        $this->need($q->compareTo(Decimal::from('0')) > 0 && $q->compareTo(Decimal::from('10000')) <= 0 && $p->compareTo(Decimal::from('0')) > 0 && $p->compareTo(Decimal::from('1')) < 0, 'INVALID_ORDER_TERMS');
        $q->rounded(0, RoundingMode::UNNECESSARY);
        $p->rounded(2, RoundingMode::UNNECESSARY);
        $fingerprint = hash('sha256', json_encode([$scenario, $side, $intent, (string) $q, (string) $p, $this->sql($at)], JSON_THROW_ON_ERROR));

        try {
            return $this->locked($actor, $account, $at, function ($a, $s, $policy) use ($request, $scenario, $side, $intent, $q, $p, $at, $definition, $fingerprint): array {
                $existing = DB::table('pm_paper_orders')->where('account_id', $a->id)->where('request_id', $request)->first();
                if ($existing) {
                    $this->need(hash_equals($existing->fingerprint, $fingerprint), 'ORDER_IDEMPOTENCY_CONFLICT');

                    return ['status' => 'existing', 'order_id' => $existing->id];
                }
                $denied = DB::table('pm_paper_journals')->where('account_id', $a->id)->where('event_key', 'deny:'.$request)->first();
                if ($denied) {
                    $this->need(hash_equals(json_decode($denied->payload, true)['fingerprint'], $fingerprint), 'ORDER_IDEMPOTENCY_CONFLICT');
                }
                $this->need(! isset($s->settlements[$scenario]), 'EVENT_AWAITING_OR_COMPLETED_SETTLEMENT');
                $entries = [];
                if ($intent === 'open') {
                    $this->need($s->paused === null, 'ACCOUNT_PAUSED');
                    $valuation = $this->valuation($a, $s, $at, $policy);
                    $this->need($valuation['nav'] !== null, 'VALUATION_UNKNOWN');
                    if (Decimal::from($valuation['drawdown_pct'])->compareTo(Decimal::from($policy['drawdown_pct'])) >= 0) {
                        $this->latch($a, $at, 'DRAWDOWN_LIMIT');

                        return ['status' => 'paused', 'reason' => 'DRAWDOWN_LIMIT'];
                    }
                    $opposite = $scenario.':'.($side === 'yes' ? 'no' : 'yes');
                    $this->need(Decimal::from($s->positions[$opposite]['quantity'] ?? '0')->compareTo(Decimal::from('0')) === 0, 'OPPOSING_EXPOSURE_UNSUPPORTED');
                    foreach ($s->orders as $o) {
                        $this->need(! (FixturePaperState::active($o) && $o['scenario'] === $scenario && $o['side'] !== $side), 'OPPOSING_ORDER_UNSUPPORTED');
                    }
                    $low = $side === 'yes' ? $definition['p_yes_low'] : FixturePaperState::sub('1', $definition['p_yes_high']);
                    $ev = app(BinaryEconomics::class)->evaluate('yes', $low, (string) $p, $policy['fee_per_contract']);
                    $this->need(Decimal::from($ev['expected_net_profit'])->compareTo(Decimal::from('0')) > 0, 'NONPOSITIVE_CONSERVATIVE_FIXTURE_EV');
                    $reserve = (string) $q->multipliedBy($p->plus(Decimal::from($policy['fee_per_contract'])));
                    $this->need(Decimal::from($s->balances['cash'])->compareTo(Decimal::from($reserve)) >= 0, 'INSUFFICIENT_CASH');
                    $this->risk($s, $policy, $scenario, $reserve);
                    $entries = ['cash' => FixturePaperState::sub('0', $reserve), 'reserved' => $reserve];
                } else {
                    $held = $s->positions[$scenario.':'.$side]['quantity'] ?? '0';
                    foreach ($s->orders as $o) {
                        if (FixturePaperState::active($o) && $o['scenario'] === $scenario && $o['side'] === $side && $o['intent'] === 'close') {
                            $held = FixturePaperState::sub($held, FixturePaperState::sub($o['quantity'], $o['filled']));
                        }
                    }
                    $this->need(Decimal::from($held)->compareTo($q) >= 0, 'INSUFFICIENT_UNRESERVED_HOLDINGS');
                }
                if ($intent === 'open') {
                    $this->journal($a, 'admission-mark:'.$request, 'mark', $at, ['nav' => $valuation['nav']], []);
                }
                // Journal and immutable order terms commit atomically; replay resolves their FK.
                $journal = $this->journal($a, 'reserve:'.$request, 'reserve', $at, ['request_id' => $request], $entries);
                $orderId = DB::table('pm_paper_orders')->insertGetId(['account_id' => $a->id, 'journal_id' => $journal,
                    'request_id' => $request, 'scenario' => $scenario, 'side' => $side, 'intent' => $intent,
                    'quantity' => (string) $q, 'price_limit' => (string) $p, 'fingerprint' => $fingerprint,
                    'decided_at' => $this->sql($at), 'expires_at' => $this->sql($at->addSeconds($policy['order_lifetime_seconds']))]);

                // The immutable journal references request_id; replay resolves it through the order's journal_id.
                return ['status' => 'reserved', 'order_id' => $orderId];
            });
        } catch (RuntimeException $e) {
            $reason = $e->getMessage();
            if (str_starts_with($reason, 'RISK_LIMIT_') || in_array($reason, ['INSUFFICIENT_CASH', 'ACCOUNT_PAUSED', 'VALUATION_UNKNOWN',
                'INSUFFICIENT_UNRESERVED_HOLDINGS', 'OPPOSING_EXPOSURE_UNSUPPORTED', 'OPPOSING_ORDER_UNSUPPORTED', 'EVENT_AWAITING_OR_COMPLETED_SETTLEMENT', 'NONPOSITIVE_CONSERVATIVE_FIXTURE_EV'], true)) {
                DB::transaction(function () use ($actor, $account, $request, $fingerprint, $reason, $at): void {
                    $a = DB::table('pm_paper_accounts')->where('id', $account)->where('user_id', $actor->id)->lockForUpdate()->first();
                    if ($a) {
                        $last = DB::table('pm_paper_journals')->where('account_id', $a->id)->orderByDesc('id')->value('effective_at');
                        $effective = $last !== null && CarbonImmutable::parse($last)->gt($at) ? CarbonImmutable::parse($last) : $at;
                        $this->journal($a, 'deny:'.$request, 'denied', $effective, ['request_id' => $request, 'fingerprint' => $fingerprint, 'reason' => $reason, 'requested_at' => $this->sql($at)], []);
                    }
                });
            }
            throw $e;
        }
    }

    public function book(User $actor, int $account, string $key, array $book, CarbonImmutable $at): array
    {
        $this->authorize($actor, true);
        $this->need((bool) preg_match('/^[A-Za-z0-9:_-]{1,80}$/D', $key), 'INVALID_SAMPLE_KEY');
        $book = FixturePaperBook::validate($book, $at);
        $fingerprint = hash('sha256', json_encode($book, JSON_THROW_ON_ERROR));

        return $this->locked($actor, $account, $at, function ($a, $s, $policy) use ($key, $book, $fingerprint, $at): array {
            $existing = DB::table('pm_paper_books')->where('account_id', $a->id)->where(function ($q) use ($key, $book) {
                $q->where('sample_key', $key)->orWhere(fn ($q) => $q->where('scenario', $book['scenario'])->where('source_at', $this->sql(CarbonImmutable::parse($book['source_at']))));
            })->first();
            if ($existing) {
                $this->need(hash_equals($existing->fingerprint, $fingerprint), 'SOURCE_SAMPLE_CONFLICT');

                return ['status' => 'existing', 'book_id' => $existing->id];
            }
            $id = DB::table('pm_paper_books')->insertGetId(['account_id' => $a->id, 'sample_key' => $key, 'scenario' => $book['scenario'],
                'fingerprint' => $fingerprint, 'payload' => json_encode($book, JSON_THROW_ON_ERROR),
                'source_at' => $this->sql(CarbonImmutable::parse($book['source_at'])), 'retrieved_at' => $this->sql(CarbonImmutable::parse($book['retrieved_at']))]);
            $this->journal($a, 'book:'.$id, 'book', $at, ['book_id' => $id], []);
            $mark = $this->valuation($a, $s, $at, $policy);
            $this->journal($a, 'book-mark:'.$id, 'mark', $at, ['nav' => $mark['nav']], []);
            if ($mark['drawdown_pct'] !== null && Decimal::from($mark['drawdown_pct'])->compareTo(Decimal::from($policy['drawdown_pct'])) >= 0) {
                $this->latch($a, $at, 'DRAWDOWN_LIMIT');
            }

            return ['status' => 'recorded', 'book_id' => $id];
        });
    }

    public function process(User $actor, int $account, int $bookId, CarbonImmutable $at): array
    {
        $this->authorize($actor, true);

        return $this->locked($actor, $account, $at, function ($a, $s, $policy) use ($bookId, $at): array {
            $row = DB::table('pm_paper_books')->where('account_id', $a->id)->where('id', $bookId)->first();
            $this->need($row !== null, 'BOOK_NOT_OWNED');
            $book = FixturePaperBook::validate(json_decode($row->payload, true, 32, JSON_THROW_ON_ERROR), $at);
            $source = CarbonImmutable::parse($book['source_at']);
            $fresh = $source->addSeconds($policy['quote_max_age_seconds'])->gte($at);
            $count = 0;
            foreach (array_keys($s->orders) as $orderId) {
                $s = FixturePaperState::read($a);
                $o = $s->orders[$orderId];
                if (! FixturePaperState::active($o)) {
                    continue;
                }
                if (CarbonImmutable::parse($o['expires_at'])->lte($at)) {
                    $this->closeOrder($a, $o, $policy, $at, 'expire');

                    continue;
                }
                if ($o['scenario'] !== $book['scenario'] || ! $fresh || isset($s->settlements[$o['scenario']])
                    || ($s->paused !== null && $o['intent'] === 'open')
                    || $source->lt(CarbonImmutable::parse($o['decided_at'])->addSeconds($policy['latency_seconds']))
                    || $source->lte(CarbonImmutable::parse($o['decided_at']))) {
                    continue;
                }
                if ($o['intent'] === 'open') {
                    $mark = $this->valuation($a, $s, $at, $policy);
                    if ($mark['nav'] === null) {
                        continue;
                    }
                    if (Decimal::from($mark['drawdown_pct'])->compareTo(Decimal::from($policy['drawdown_pct'])) >= 0) {
                        $this->latch($a, $at, 'DRAWDOWN_LIMIT');

                        continue;
                    }
                }
                foreach ($book[$o['side']][$o['intent'] === 'open' ? 'asks' : 'bids'] as $level => [$reference, $depth]) {
                    $s = FixturePaperState::read($a);
                    $o = $s->orders[$orderId];
                    if (! FixturePaperState::active($o)) {
                        break;
                    }
                    $price = FixturePaperBook::price($o['intent'], $reference, $policy);
                    $comparison = Decimal::from($price)->compareTo(Decimal::from($o['price_limit']));
                    if (($o['intent'] === 'open' && $comparison > 0) || ($o['intent'] === 'close' && $comparison < 0)) {
                        continue;
                    }
                    $used = '0';
                    foreach (DB::table('pm_paper_fills as f')->join('pm_paper_orders as o', 'o.id', '=', 'f.order_id')
                        ->where('f.book_id', $bookId)->where('f.level', $level)->where('o.side', $o['side'])->where('o.intent', $o['intent'])->select('f.quantity')->get() as $fill) {
                        $used = FixturePaperState::add($used, $fill->quantity);
                    }
                    $available = Decimal::from($depth)->minus(Decimal::from($used));
                    $remaining = Decimal::from($o['quantity'])->minus(Decimal::from($o['filled']));
                    $quantity = $remaining->compareTo($available) < 0 ? $remaining : $available;
                    if ($quantity->compareTo(Decimal::from('0')) <= 0) {
                        continue;
                    }
                    $fee = $quantity->multipliedBy(Decimal::from($policy['fee_per_contract']));
                    $gross = $quantity->multipliedBy(Decimal::from($price));
                    if ($o['intent'] === 'close' && $gross->compareTo($fee) < 0) {
                        continue;
                    }
                    if ($o['intent'] === 'open') {
                        $before = FixturePaperState::commitment($o, $policy);
                        $after = (string) $remaining->minus($quantity)->multipliedBy(Decimal::from($o['price_limit'])->plus(Decimal::from($policy['fee_per_contract'])));
                        $release = Decimal::from($before)->minus(Decimal::from($after));
                        $entries = ['reserved' => (string) Decimal::from('0')->minus($release), 'cash' => (string) $release->minus($gross)->minus($fee),
                            'inventory' => (string) $gross, 'fees' => (string) $fee];
                    } else {
                        $p = $s->positions[$o['scenario'].':'.$o['side']];
                        $this->need($quantity->compareTo(Decimal::from($p['quantity'])) <= 0, 'OVERSELL_REFUSED');
                        $basis = FixturePaperState::allocation($p['gross_basis'], (string) $quantity, $p['quantity']);
                        $entries = ['cash' => (string) $gross->minus($fee), 'inventory' => FixturePaperState::sub('0', $basis),
                            'fees' => (string) $fee, 'realized' => (string) Decimal::from($basis)->minus($gross)];
                    }
                    $journal = $this->journal($a, 'fill:'.$orderId.':'.$bookId.':'.$level, 'fill', $at, ['book_id' => $bookId, 'order_id' => $orderId], $entries);
                    DB::table('pm_paper_fills')->insert(['order_id' => $orderId, 'book_id' => $bookId, 'journal_id' => $journal, 'level' => $level,
                        'quantity' => (string) $quantity, 'price' => $price, 'fee' => (string) $fee]);
                    $count++;
                }
            }
            $s = FixturePaperState::read($a);
            $mark = $this->valuation($a, $s, $at, $policy);
            $this->journal($a, 'mark:'.$bookId.':'.hash('sha256', $this->sql($at)), 'mark', $at, ['nav' => $mark['nav']], []);
            if ($mark['drawdown_pct'] !== null && Decimal::from($mark['drawdown_pct'])->compareTo(Decimal::from($policy['drawdown_pct'])) >= 0) {
                $this->latch($a, $at, 'DRAWDOWN_LIMIT');
            }

            return ['status' => 'processed', 'fill_count' => $count, 'valuation' => $mark];
        });
    }

    public function expire(User $actor, int $account, CarbonImmutable $at): array
    {
        return $this->locked($actor, $account, $at, function ($a, $s, $policy) use ($at): array {
            foreach ($s->orders as $o) {
                if (FixturePaperState::active($o) && CarbonImmutable::parse($o['expires_at'])->lte($at)) {
                    $this->closeOrder($a, $o, $policy, $at, 'expire');
                }
            }

            return ['status' => 'expired_due_orders'];
        });
    }

    public function cancel(User $actor, int $account, int $orderId, CarbonImmutable $at): array
    {
        return $this->locked($actor, $account, $at, function ($a, $s, $policy) use ($orderId, $at): array {
            $this->need(isset($s->orders[$orderId]), 'ORDER_NOT_OWNED');
            if (FixturePaperState::active($s->orders[$orderId])) {
                $this->closeOrder($a, $s->orders[$orderId], $policy, $at, 'cancel');
            }

            return ['status' => 'cancelled'];
        });
    }

    public function settle(User $actor, int $account, string $scenario, int $version, string $outcome, CarbonImmutable $at): array
    {
        FixturePaperPolicy::scenario($scenario);
        $this->need($version > 0 && $version <= 100 && in_array($outcome, ['yes', 'no', 'pending', 'contested', 'void'], true), 'INVALID_FIXTURE_SETTLEMENT');
        $fingerprint = hash('sha256', json_encode([$scenario, $version, $outcome], JSON_THROW_ON_ERROR));

        return $this->locked($actor, $account, $at, function ($a, $s, $policy) use ($scenario, $version, $outcome, $at, $fingerprint): array {
            $existing = DB::table('pm_paper_settlements')->where('account_id', $a->id)->where('scenario', $scenario)->where('version', $version)->first();
            if ($existing) {
                $this->need(hash_equals($existing->fingerprint, $fingerprint), 'SETTLEMENT_VERSION_CONFLICT');

                return ['status' => 'existing'];
            }
            $previous = $s->settlements[$scenario] ?? null;
            $this->need($version === ($previous['version'] ?? 0) + 1, 'SETTLEMENT_VERSION_GAP');
            $final = in_array($outcome, ['yes', 'no', 'void'], true);
            $this->need(! ($previous['final'] ?? false) || $final, 'FINAL_OUTCOME_CANNOT_BECOME_PENDING');
            foreach ($s->orders as $o) {
                if ($o['scenario'] === $scenario && FixturePaperState::active($o)) {
                    $this->closeOrder($a, $o, $policy, $at, 'cancel');
                }
            }
            $s = FixturePaperState::read($a);
            $positions = ($previous['final'] ?? false) ? $previous['positions'] : array_filter($s->positions, fn ($p) => $p['scenario'] === $scenario);
            $paid = $grossBasis = '0';
            foreach ($positions as $p) {
                $grossBasis = FixturePaperState::add($grossBasis, $p['gross_basis']);
                if ($final && ($outcome === $p['side'] || $outcome === 'void')) {
                    $paid = FixturePaperState::add($paid, $outcome === 'void' ? $p['gross_basis'] : $p['quantity']);
                }
            }
            $delta = $final ? FixturePaperState::sub($paid, $previous['paid'] ?? '0') : '0';
            if (Decimal::from($s->balances['cash'])->plus(Decimal::from($delta))->compareTo(Decimal::from('0')) < 0) {
                $this->journal($a, 'correction-pending:'.$scenario.':'.$version.':'.$fingerprint, 'correction_pending', $at, ['scenario' => $scenario, 'version' => $version, 'outcome' => $outcome], []);
                $this->latch($a, $at, 'UNFUNDED_SETTLEMENT_CORRECTION');

                return ['status' => 'pending_review', 'reason' => 'UNFUNDED_SETTLEMENT_CORRECTION'];
            }
            $firstFinal = $final && ! ($previous['final'] ?? false);
            $entries = $final ? ['cash' => $delta, 'inventory' => $firstFinal ? FixturePaperState::sub('0', $grossBasis) : '0',
                'realized' => FixturePaperState::sub($firstFinal ? $grossBasis : '0', $delta)] : [];
            $payload = ['origin' => 'synthetic_fixture_declared_outcome', 'final' => $final, 'positions' => $positions,
                'paid' => $final ? $paid : '0', 'void_policy' => $policy['void_policy']];
            $journal = $this->journal($a, 'settle:'.$scenario.':'.$version, 'settlement', $at, ['scenario' => $scenario, 'version' => $version, 'outcome' => $outcome], $entries);
            DB::table('pm_paper_settlements')->insert(['account_id' => $a->id, 'journal_id' => $journal, 'scenario' => $scenario,
                'version' => $version, 'outcome' => $outcome, 'fingerprint' => $fingerprint, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);

            $mark = $this->valuation($a, FixturePaperState::read($a), $at, $policy);
            $this->journal($a, 'settlement-mark:'.$scenario.':'.$version, 'mark', $at, ['nav' => $mark['nav']], []);
            if ($mark['drawdown_pct'] !== null && Decimal::from($mark['drawdown_pct'])->compareTo(Decimal::from($policy['drawdown_pct'])) >= 0) {
                $this->latch($a, $at, 'DRAWDOWN_LIMIT');
            }

            return ['status' => $final ? 'settled' : 'pending', 'payout_delta' => $delta];
        });
    }

    public function pause(User $actor, int $account, CarbonImmutable $at): array
    {
        return $this->locked($actor, $account, $at, function ($a) use ($at): array {
            $this->latch($a, $at, 'OPERATOR_REVIEW_REQUIRED');

            return ['status' => 'paused'];
        });
    }

    public function finishDemo(User $actor, int $account, array $context, CarbonImmutable $at): array
    {
        $this->authorize($actor, true);

        return $this->locked($actor, $account, $at, function ($a) use ($context, $at): array {
            $this->journal($a, 'demo_done', 'demo_done', $at, $context + ['mode' => 'synthetic_accounting_acceptance'], []);

            return ['status' => 'demonstrated'];
        });
    }

    public function reconcile(User $actor, int $account, CarbonImmutable $at): array
    {
        return $this->locked($actor, $account, $at, fn () => ['status' => 'reconciled']);
    }

    public function report(User $actor, int $account, CarbonImmutable $at): array
    {
        $this->authorize($actor, false);

        // Serialize report with writers to avoid observing inconsistent multi-query projections.
        return DB::transaction(function () use ($actor, $account, $at): array {
            $a = DB::table('pm_paper_accounts')->where('id', $account)->where('user_id', $actor->id)->lockForUpdate()->first();
            $this->need($a !== null, 'ACCOUNT_NOT_OWNED');
            $s = FixturePaperState::read($a);
            $this->need($s->lastAt === null || CarbonImmutable::parse($s->lastAt)->lte($at), 'REPORT_CUTOFF_PREDATES_LEDGER');
            $policy = json_decode($a->policy, true);
            $feeBasis = '0';
            foreach ($s->positions as $p) {
                $feeBasis = FixturePaperState::add($feeBasis, $p['fee_basis']);
            }

            return ['account_id' => $account, 'mode' => 'SYNTHETIC FIXTURE / PAPER ONLY', 'policy' => $policy,
                'state' => $s->errors !== [] ? 'reconciliation_required' : ($s->paused === null ? 'active' : 'paused'), 'pause_reason' => $s->paused,
                'reconciliation_errors' => $s->errors, 'balances' => $s->balances, 'positions' => array_values($s->positions), 'orders' => array_values($s->orders),
                'realized_net' => FixturePaperState::add(FixturePaperState::sub(FixturePaperState::sub('0', $s->balances['realized']), $s->balances['fees']), $feeBasis),
                'valuation' => $s->errors === [] ? $this->valuation($a, $s, $at, $policy) : ['nav' => null, 'unrealized_net' => null, 'drawdown_pct' => null, 'reason' => 'LEDGER_MISMATCH'], 'last_effective_at' => $s->lastAt,
                'journals' => DB::table('pm_paper_journals')->where('account_id', $account)->orderBy('id')->get()->map(function ($row) {
                    return (array) $row + ['entries' => DB::table('pm_paper_entries')->where('journal_id', $row->id)->orderBy('id')->get()->map(fn ($entry) => (array) $entry)->all()];
                })->all(),
                'settlements' => DB::table('pm_paper_settlements')->where('account_id', $account)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()];
        });
    }

    private function locked(User $actor, int $account, CarbonImmutable $at, callable $action): array
    {
        $this->authorize($actor, false);
        $this->time($at);

        try {
            return DB::transaction(function () use ($actor, $account, $at, $action): array {
                $a = DB::table('pm_paper_accounts')->where('id', $account)->where('user_id', $actor->id)->lockForUpdate()->first();
                $this->need($a !== null, 'ACCOUNT_NOT_OWNED');
                $s = FixturePaperState::read($a);
                if ($s->errors !== []) {
                    $this->latch($a, $at, 'LEDGER_MISMATCH');

                    return ['status' => 'paused', 'reason' => 'LEDGER_MISMATCH', 'errors' => $s->errors];
                }
                $result = $action($a, $s, json_decode($a->policy, true, 32, JSON_THROW_ON_ERROR));
                $this->need(FixturePaperState::read($a)->errors === [], 'POST_WRITE_RECONCILIATION_FAILED');

                return $result;
            });
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'POST_WRITE_RECONCILIATION_FAILED') {
                throw $e;
            }

            return DB::transaction(function () use ($actor, $account, $at): array {
                $a = DB::table('pm_paper_accounts')->where('id', $account)->where('user_id', $actor->id)->lockForUpdate()->first();
                $this->latch($a, $at, 'POST_WRITE_RECONCILIATION_FAILED');

                return ['status' => 'paused', 'reason' => 'POST_WRITE_RECONCILIATION_FAILED'];
            });
        }
    }

    private function closeOrder(object $a, array $o, array $policy, CarbonImmutable $at, string $kind): void
    {
        $reserve = $o['intent'] === 'open' ? FixturePaperState::commitment($o, $policy) : '0';
        $this->journal($a, 'close:'.$o['id'], $kind, $at, ['order_id' => $o['id']],
            ['cash' => $reserve, 'reserved' => FixturePaperState::sub('0', $reserve)]);
    }

    private function latch(object $a, CarbonImmutable $at, string $reason): void
    {
        $this->journal($a, 'pause:'.$reason, 'pause', $at, ['reason' => $reason], []);
        $s = FixturePaperState::read($a);
        if ($s->errors !== []) {
            return; // Never move cash using a damaged projection.
        }
        // Release new-entry reservations even while paused; risk-reducing exits remain available.
        foreach ($s->orders as $o) {
            if (FixturePaperState::active($o) && $o['intent'] === 'open') {
                $this->closeOrder($a, $o, json_decode($a->policy, true), $at, 'cancel');
            }
        }
    }

    private function risk(FixturePaperState $s, array $policy, string $scenario, string $new): void
    {
        $exposure = [];
        foreach ($s->positions as $p) {
            $exposure[$p['scenario']] = FixturePaperState::add($exposure[$p['scenario']] ?? '0', FixturePaperState::add($p['gross_basis'], $p['fee_basis']));
        }
        foreach ($s->orders as $o) {
            if (FixturePaperState::active($o) && $o['intent'] === 'open') {
                $exposure[$o['scenario']] = FixturePaperState::add($exposure[$o['scenario']] ?? '0', FixturePaperState::commitment($o, $policy));
            }
        }
        $exposure[$scenario] = FixturePaperState::add($exposure[$scenario] ?? '0', $new);
        $group = FixturePaperPolicy::scenario($scenario)['group'];
        $groupExposure = $total = '0';
        foreach ($exposure as $key => $amount) {
            $total = FixturePaperState::add($total, $amount);
            if (FixturePaperPolicy::scenario($key)['group'] === $group) {
                $groupExposure = FixturePaperState::add($groupExposure, $amount);
            }
        }
        foreach (['event_loss_pct' => $exposure[$scenario], 'group_loss_pct' => $groupExposure, 'total_loss_pct' => $total] as $key => $amount) {
            $cap = Decimal::from($policy['starting_cash'])->multipliedBy(Decimal::from($policy[$key]))->dividedBy(Decimal::from('100'), 18);
            $this->need(Decimal::from($amount)->compareTo($cap) <= 0, 'RISK_LIMIT_'.$key);
        }
    }

    private function valuation(object $a, FixturePaperState $s, CarbonImmutable $at, array $policy): array
    {
        $mark = '0';
        foreach ($s->positions as $p) {
            if (Decimal::from($p['quantity'])->compareTo(Decimal::from('0')) === 0) {
                continue;
            }
            if (isset($s->settlements[$p['scenario']]) && ! $s->settlements[$p['scenario']]['final']) {
                return ['nav' => null, 'unrealized_net' => null, 'drawdown_pct' => null, 'reason' => 'SETTLEMENT_PENDING'];
            }
            $row = DB::table('pm_paper_books')->where('account_id', $a->id)->where('scenario', $p['scenario'])
                ->where('source_at', '<=', $this->sql($at))->where('retrieved_at', '<=', $this->sql($at))->orderByDesc('source_at')->first();
            if (! $row || CarbonImmutable::parse($row->source_at)->addSeconds($policy['quote_max_age_seconds'])->lt($at)) {
                return ['nav' => null, 'unrealized_net' => null, 'drawdown_pct' => null, 'reason' => 'MARK_MISSING_OR_STALE'];
            }
            $book = json_decode($row->payload, true);
            $remaining = Decimal::from($p['quantity']);
            foreach ($book[$p['side']]['bids'] as $level => [$price, $quantity]) {
                $used = '0';
                foreach (DB::table('pm_paper_fills as f')->join('pm_paper_orders as o', 'o.id', '=', 'f.order_id')
                    ->where('f.book_id', $row->id)->where('f.level', $level)->where('o.side', $p['side'])->where('o.intent', 'close')->select('f.quantity')->get() as $fill) {
                    $used = FixturePaperState::add($used, $fill->quantity);
                }
                $quantity = FixturePaperState::sub($quantity, $used);
                if (Decimal::from($quantity)->compareTo(Decimal::from('0')) <= 0) {
                    continue;
                }
                $q = $remaining->compareTo(Decimal::from($quantity)) < 0 ? $remaining : Decimal::from($quantity);
                $net = Decimal::from(FixturePaperBook::price('close', $price, $policy))->minus(Decimal::from($policy['fee_per_contract']));
                if ($net->compareTo(Decimal::from('0')) < 0) {
                    return ['nav' => null, 'unrealized_net' => null, 'drawdown_pct' => null, 'reason' => 'MARK_FEES_EXCEED_PROCEEDS'];
                }
                $mark = FixturePaperState::add($mark, (string) $q->multipliedBy($net));
                $remaining = $remaining->minus($q);
                if ($remaining->compareTo(Decimal::from('0')) === 0) {
                    break;
                }
            }
            if ($remaining->compareTo(Decimal::from('0')) > 0) {
                return ['nav' => null, 'unrealized_net' => null, 'drawdown_pct' => null, 'reason' => 'MARK_DEPTH_MISSING'];
            }
        }
        $basis = $fees = '0';
        foreach ($s->positions as $p) {
            $basis = FixturePaperState::add($basis, $p['gross_basis']);
            $fees = FixturePaperState::add($fees, $p['fee_basis']);
        }
        $nav = Decimal::from($s->balances['cash'])->plus(Decimal::from($s->balances['reserved']))->plus(Decimal::from($mark));
        $drawdown = Decimal::from($s->peak)->minus($nav);
        $drawdown = $drawdown->compareTo(Decimal::from('0')) < 0 ? Decimal::from('0') : $drawdown;

        return ['nav' => (string) $nav, 'unrealized_net' => FixturePaperState::sub(FixturePaperState::sub($mark, $basis), $fees),
            'drawdown_pct' => (string) $drawdown->multipliedBy(Decimal::from('100'))->dividedBy(Decimal::from($s->peak), 18), 'reason' => null];
    }

    private function journal(object $a, string $key, string $kind, CarbonImmutable $at, array $payload, array $entries): int
    {
        $existing = DB::table('pm_paper_journals')->where('account_id', $a->id)->where('event_key', $key)->first();
        if ($existing) {
            return $existing->id;
        }
        $last = DB::table('pm_paper_journals')->where('account_id', $a->id)->orderByDesc('id')->value('effective_at');
        $this->need($last === null || CarbonImmutable::parse($last)->lte($at), 'SIMULATION_TIME_REGRESSION');
        $sum = Decimal::from('0');
        foreach ($entries as $amount) {
            $sum = $sum->plus(Decimal::from($amount));
        }
        $this->need($sum->compareTo(Decimal::from('0')) === 0, 'UNBALANCED_WRITE_REFUSED');
        $id = DB::table('pm_paper_journals')->insertGetId(['account_id' => $a->id, 'event_key' => $key, 'kind' => $kind,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'effective_at' => $this->sql($at), 'recorded_at' => $this->sql(CarbonImmutable::now('UTC'))]);
        foreach ($entries as $ledger => $amount) {
            DB::table('pm_paper_entries')->insert(['journal_id' => $id, 'ledger_account' => $ledger, 'amount' => $amount]);
        }

        return $id;
    }

    private function authorize(User $actor, bool $entry): void
    {
        Gate::forUser($actor)->authorize('operate-finances');
        if ($entry) {
            app(PredictionConfiguration::class)->validate();
            $this->need(config('prediction_markets.enabled') === true && config('prediction_markets.paper_enabled') === true, 'FIXTURE_PAPER_DISABLED');
        }
    }

    private function uuid(string $request): void
    {
        $this->need(Str::isUuid($request), 'UUID_REQUEST_REQUIRED');
    }

    private function time(CarbonImmutable $at): void
    {
        $this->need($at->lte(CarbonImmutable::now('UTC')), 'FUTURE_EFFECTIVE_TIME');
    }

    private function sql(CarbonImmutable $at): string
    {
        return $at->utc()->format('Y-m-d H:i:s.u');
    }

    private function need(bool $condition, string $reason): void
    {
        if (! $condition) {
            throw new RuntimeException($reason);
        }
    }
}
