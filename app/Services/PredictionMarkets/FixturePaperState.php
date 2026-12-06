<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Rebuild projections from immutable records. No second writer or persisted position cache. */
final class FixturePaperState
{
    public array $balances = ['cash' => '0', 'reserved' => '0', 'inventory' => '0', 'fees' => '0', 'capital' => '0', 'realized' => '0'];

    public array $orders = [];

    public array $positions = [];

    public array $settlements = [];

    public array $errors = [];

    public ?string $paused = null;

    public ?string $lastAt = null;

    public string $peak;

    private string $expectedRealized = '0';

    private string $expectedFees = '0';

    public static function read(object $account): self
    {
        $s = new self;
        $policy = json_decode($account->policy, true, 32, JSON_THROW_ON_ERROR);
        $s->peak = $policy['starting_cash'];
        if (! hash_equals($account->policy_hash, hash('sha256', $account->policy)) || $policy['version'] !== FixturePaperPolicy::VERSION || $policy['mode'] !== 'synthetic_fixture_only') {
            $s->errors[] = 'POLICY_MISMATCH';
        }
        foreach (DB::table('pm_paper_orders')->where('account_id', $account->id)->orderBy('id')->get() as $order) {
            $s->orders[$order->id] = (array) $order + ['filled' => '0', 'status' => 'unreserved'];
        }
        $fills = DB::table('pm_paper_fills as f')->join('pm_paper_orders as o', 'o.id', '=', 'f.order_id')
            ->where('o.account_id', $account->id)->select('f.*')->get()->keyBy('journal_id');
        $books = DB::table('pm_paper_books')->where('account_id', $account->id)->get()->keyBy('id');
        $consumed = [];
        $settlements = DB::table('pm_paper_settlements')->where('account_id', $account->id)->get()->keyBy('journal_id');
        $journals = DB::table('pm_paper_journals')->where('account_id', $account->id)->orderBy('id')->get();
        $entries = DB::table('pm_paper_entries')->whereIn('journal_id', $journals->pluck('id'))->get()->groupBy('journal_id');
        foreach ($journals as $j) {
            $data = json_decode($j->payload, true, 32, JSON_THROW_ON_ERROR);
            $total = Decimal::from('0');
            foreach ($entries->get($j->id, collect()) as $entry) {
                if (! array_key_exists($entry->ledger_account, $s->balances)) {
                    $s->errors[] = 'UNKNOWN_LEDGER_ACCOUNT';

                    continue;
                }
                $total = $total->plus(Decimal::from($entry->amount));
                $s->balances[$entry->ledger_account] = self::add($s->balances[$entry->ledger_account], $entry->amount);
            }
            if ($total->compareTo(Decimal::from('0')) !== 0) {
                $s->errors[] = 'UNBALANCED_JOURNAL';
            }
            $s->lastAt = $j->effective_at;
            if ($j->kind === 'reserve') {
                foreach ($s->orders as &$order) {
                    if ($order['journal_id'] === $j->id) {
                        $order['status'] = 'open';
                    }
                }
                unset($order);
            } elseif ($j->kind === 'fill') {
                $fill = $fills->get($j->id);
                if (! $fill || ! isset($s->orders[$fill->order_id])) {
                    $s->errors[] = 'FILL_EVIDENCE_MISSING';

                    continue;
                }
                $o = &$s->orders[$fill->order_id];
                $bookRow = $books->get($fill->book_id);
                if (! $bookRow || $bookRow->scenario !== $o['scenario'] || ! self::active($o)) {
                    $s->errors[] = 'INVALID_FILL_ORIGIN';

                    continue;
                }
                try {
                    $book = FixturePaperBook::validate(json_decode($bookRow->payload, true, 32, JSON_THROW_ON_ERROR), CarbonImmutable::parse($j->effective_at));
                    $level = $book[$o['side']][$o['intent'] === 'open' ? 'asks' : 'bids'][$fill->level] ?? null;
                    if ($level === null) {
                        $s->errors[] = 'FILL_LEVEL_MISSING';

                        continue;
                    }
                    $sample = $fill->book_id.':'.$o['side'].':'.$o['intent'].':'.$fill->level;
                    $consumed[$sample] = self::add($consumed[$sample] ?? '0', $fill->quantity);
                    $price = FixturePaperBook::price($o['intent'], $level[0], $policy);
                    $comparison = Decimal::from($fill->price)->compareTo(Decimal::from($o['price_limit']));
                    if (Decimal::from($consumed[$sample])->compareTo(Decimal::from($level[1])) > 0
                        || Decimal::from($price)->compareTo(Decimal::from($fill->price)) !== 0
                        || ($o['intent'] === 'open' ? $comparison > 0 : $comparison < 0)
                        || CarbonImmutable::parse($bookRow->source_at)->lt(CarbonImmutable::parse($o['decided_at'])->addSeconds($policy['latency_seconds']))
                        || CarbonImmutable::parse($bookRow->source_at)->addSeconds($policy['quote_max_age_seconds'])->lt(CarbonImmutable::parse($j->effective_at))
                        || CarbonImmutable::parse($j->effective_at)->gte(CarbonImmutable::parse($o['expires_at']))) {
                        $s->errors[] = 'FILL_CAUSALITY_PRICE_OR_DEPTH_MISMATCH';
                    }
                } catch (\Throwable) {
                    $s->errors[] = 'INVALID_FILL_BOOK';

                    continue;
                }
                $key = $o['scenario'].':'.$o['side'];
                $p = $s->positions[$key] ?? self::emptyPosition($o['scenario'], $o['side']);
                $gross = (string) Decimal::from($fill->quantity)->multipliedBy(Decimal::from($fill->price));
                $s->expectedFees = self::add($s->expectedFees, $fill->fee);
                $expectedFee = Decimal::from($policy['fee_per_contract'])->multipliedBy(Decimal::from($fill->quantity));
                if ($expectedFee->compareTo(Decimal::from($fill->fee)) !== 0) {
                    $s->errors[] = 'FEE_MISMATCH';
                }
                if ($o['intent'] === 'open') {
                    $p['quantity'] = self::add($p['quantity'], $fill->quantity);
                    $p['gross_basis'] = self::add($p['gross_basis'], $gross);
                    $p['fee_basis'] = self::add($p['fee_basis'], $fill->fee);
                } else {
                    if (Decimal::from($fill->quantity)->compareTo(Decimal::from($p['quantity'])) > 0) {
                        $s->errors[] = 'OVERSELL';

                        continue;
                    }
                    $basis = self::allocation($p['gross_basis'], $fill->quantity, $p['quantity']);
                    $feeBasis = self::allocation($p['fee_basis'], $fill->quantity, $p['quantity']);
                    $p['quantity'] = self::sub($p['quantity'], $fill->quantity);
                    $p['gross_basis'] = self::sub($p['gross_basis'], $basis);
                    $p['fee_basis'] = self::sub($p['fee_basis'], $feeBasis);
                    $s->expectedRealized = self::add($s->expectedRealized, self::sub($gross, $basis));
                }
                $s->positions[$key] = $p;
                $o['filled'] = self::add($o['filled'], $fill->quantity);
                $cmp = Decimal::from($o['filled'])->compareTo(Decimal::from($o['quantity']));
                if ($cmp > 0) {
                    $s->errors[] = 'OVERFILL';
                }
                $o['status'] = $cmp === 0 ? 'filled' : 'partial';
                unset($o);
            } elseif (in_array($j->kind, ['cancel', 'expire'], true)) {
                $s->orders[$data['order_id']]['status'] = $j->kind;
            } elseif ($j->kind === 'settlement') {
                $row = $settlements->get($j->id);
                if (! $row) {
                    $s->errors[] = 'SETTLEMENT_EVIDENCE_MISSING';

                    continue;
                }
                $previous = $s->settlements[$row->scenario] ?? null;
                $payload = json_decode($row->payload, true, 32, JSON_THROW_ON_ERROR);
                if ($payload['final']) {
                    $priorPayout = $previous['paid'] ?? '0';
                    $basis = '0';
                    if (! ($previous['final'] ?? false)) {
                        foreach ($payload['positions'] as $key => $position) {
                            if (($s->positions[$key] ?? self::emptyPosition($position['scenario'], $position['side'])) !== $position) {
                                $s->errors[] = 'SETTLEMENT_POSITION_MISMATCH';
                            }
                            $basis = self::add($basis, $position['gross_basis']);
                            $s->positions[$key] = self::emptyPosition($position['scenario'], $position['side']);
                        }
                    }
                    $s->expectedRealized = self::add($s->expectedRealized, self::sub(self::sub($payload['paid'], $priorPayout), $basis));
                }
                $s->settlements[$row->scenario] = $payload + ['version' => $row->version, 'outcome' => $row->outcome];
            } elseif ($j->kind === 'pause') {
                $s->paused = $data['reason'];
            } elseif ($j->kind === 'mark' && $data['nav'] !== null && Decimal::from($data['nav'])->compareTo(Decimal::from($s->peak)) > 0) {
                $s->peak = $data['nav'];
            }
        }
        $reserved = $inventory = '0';
        foreach ($s->orders as $o) {
            if ($o['status'] === 'unreserved') {
                $s->errors[] = 'ORDER_JOURNAL_MISSING';
            }
            if (self::active($o) && $o['intent'] === 'open') {
                $reserved = self::add($reserved, self::commitment($o, $policy));
            }
        }
        foreach ($s->positions as $p) {
            $inventory = self::add($inventory, $p['gross_basis']);
        }
        foreach (['reserved' => $reserved, 'inventory' => $inventory, 'fees' => $s->expectedFees,
            'capital' => self::sub('0', $policy['starting_cash']), 'realized' => self::sub('0', $s->expectedRealized)] as $key => $expected) {
            if (Decimal::from($s->balances[$key])->compareTo(Decimal::from($expected)) !== 0) {
                $s->errors[] = strtoupper($key).'_MISMATCH';
            }
        }
        foreach (['cash', 'reserved', 'inventory', 'fees'] as $key) {
            if (Decimal::from($s->balances[$key])->compareTo(Decimal::from('0')) < 0) {
                $s->errors[] = 'NEGATIVE_'.$key;
            }
        }
        $s->errors = array_values(array_unique($s->errors));

        return $s;
    }

    public static function active(array $order): bool
    {
        return in_array($order['status'], ['open', 'partial'], true);
    }

    public static function emptyPosition(string $scenario, string $side): array
    {
        return ['scenario' => $scenario, 'side' => $side, 'quantity' => '0', 'gross_basis' => '0', 'fee_basis' => '0'];
    }

    public static function commitment(array $order, array $policy): string
    {
        return (string) Decimal::from(self::sub($order['quantity'], $order['filled']))
            ->multipliedBy(Decimal::from($order['price_limit'])->plus(Decimal::from($policy['fee_per_contract'])));
    }

    public static function allocation(string $basis, string $quantity, string $total): string
    {
        if (Decimal::from($quantity)->compareTo(Decimal::from($total)) === 0) {
            return $basis;
        }

        return (string) Decimal::from($basis)->multipliedBy(Decimal::from($quantity))->dividedBy(Decimal::from($total), 18);
    }

    public static function add(string $a, string $b): string
    {
        return (string) Decimal::from($a)->plus(Decimal::from($b));
    }

    public static function sub(string $a, string $b): string
    {
        return (string) Decimal::from($a)->minus(Decimal::from($b));
    }
}
