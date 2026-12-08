<?php

declare(strict_types=1);

namespace App\Services\PredictionMarkets;

use App\Support\Mcp\Decimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Forward paper capture of the pre-registered L10 rule on KXBTC15M
 * (docs/mcp-trading/KALSHI-HISTORICAL-PRICE-TESTS.md, "Forward paper pre-registration").
 * Public GETs only. No account client, ledger, order or execution dependency.
 */
final class KalshiBtc15mPaper
{
    public const RULE_VERSION = 'kalshi_btc15m_l10_v1';

    public const LOW = '0.15';

    public const HIGH = '0.85';

    public const WINDOW_LATEST = 540;

    public const WINDOW_EARLIEST = 600;

    public const FEE_COEFFICIENT = '0.07';

    private const SETTLE_BATCH = 12;

    private const MAX_LEVELS = 1000;

    private const TOP_LEVELS = 10;

    public function __construct(private PublicResearchHttp $http) {}

    public function enabled(): bool
    {
        return config('kalshi.btc15m_paper_enabled') === true;
    }

    public function run(): array
    {
        if (! $this->enabled()) {
            return ['status' => 'disabled'];
        }
        $settled = $this->settle();
        $captured = $this->capture();

        return ['status' => $captured['status'] === 'complete' && $settled['status'] === 'complete' ? 'complete' : 'partial',
            'rule_version' => self::RULE_VERSION, 'capture' => $captured, 'settlement' => $settled,
            'orders_placed' => 0, 'execution_authorized' => false];
    }

    public function capture(): array
    {
        try {
            $list = $this->http->get('kalshi_btc15m_open');
        } catch (Throwable $e) {
            return ['status' => 'failed', 'reason' => self::reason($e)];
        }
        $markets = $list['payload']['markets'] ?? null;
        if (! is_array($markets) || ! array_is_list($markets) || count($markets) > 20) {
            return ['status' => 'failed', 'reason' => 'MARKET_LIST_MALFORMED'];
        }
        $series = null;
        $recorded = [];
        foreach ($markets as $market) {
            $ticker = is_array($market) ? ($market['ticker'] ?? null) : null;
            $close = is_array($market) ? self::closeAt($market['close_time'] ?? null) : null;
            if (! is_string($ticker) || ! PublicResearchHttp::btc15mTicker($ticker) || $close === null) {
                continue;
            }
            if ($this->exists($ticker)) {
                continue;
            }
            $remaining = self::secondsUntil($close, CarbonImmutable::now('UTC'));
            if ($remaining->compareTo(Decimal::from((string) self::WINDOW_EARLIEST)) > 0) {
                continue; // too early; a later scheduler run decides
            }
            if ($remaining->compareTo(Decimal::from((string) self::WINDOW_LATEST)) < 0) {
                $recorded[] = $this->insert($ticker, $close, ['status' => 'missed', 'reason' => 'NO_READ_IN_DECISION_WINDOW',
                    'market_raw_hash' => $list['raw_hash']]);

                continue;
            }
            try {
                $series ??= $this->http->get('kalshi_btc15m_series');
                $book = $this->http->get('kalshi_btc15m_book', ['ticker' => $ticker]);
            } catch (Throwable $e) {
                // Not recorded: a later run inside the window may still read it, otherwise it is recorded as missed.
                return ['status' => 'failed', 'reason' => self::reason($e), 'recorded' => $recorded];
            }
            $recorded[] = $this->insert($ticker, $close, $this->decide($close, $list, $series, $book));
        }

        return ['status' => 'complete', 'open_markets' => count($markets), 'recorded' => $recorded];
    }

    /** The deterministic L10 decision from one book read. */
    public function decide(CarbonImmutable $close, array $list, array $series, array $book): array
    {
        $base = ['market_raw_hash' => $list['raw_hash'], 'series_raw_hash' => $series['raw_hash'],
            'book_raw_hash' => $book['raw_hash'], 'retrieved_at' => $book['retrieved_at']];
        $seconds = self::secondsUntil($close, CarbonImmutable::parse($book['retrieved_at']));
        $base['seconds_before_close'] = (string) $seconds->rounded(3, RoundingMode::DOWN);
        if ($seconds->compareTo(Decimal::from((string) self::WINDOW_LATEST)) < 0
            || $seconds->compareTo(Decimal::from((string) self::WINDOW_EARLIEST)) > 0) {
            return $base + ['status' => 'missed', 'reason' => 'READ_OUTSIDE_DECISION_WINDOW'];
        }
        $s = $series['payload']['series'] ?? null;
        $multiplier = is_array($s) ? ($s['fee_multiplier'] ?? null) : null;
        if (! is_array($s) || ($s['ticker'] ?? null) !== 'KXBTC15M' || ($s['fee_type'] ?? null) !== 'quadratic'
            || ! is_string($multiplier) || ! preg_match('/^\d{1,4}(?:\.\d{1,8})?$/D', $multiplier)) {
            return $base + ['status' => 'unusable', 'reason' => 'FEE_TERMS_UNREVIEWED'];
        }
        $base += ['fee_type' => 'quadratic', 'fee_multiplier' => $multiplier];
        try {
            [$yesBids, $noBids] = self::levels($book['payload']['orderbook_fp'] ?? null);
        } catch (Throwable) {
            return $base + ['status' => 'unusable', 'reason' => 'BOOK_MALFORMED'];
        }
        $base['book_top'] = json_encode(['yes_bids' => array_slice($yesBids, 0, self::TOP_LEVELS),
            'no_bids' => array_slice($noBids, 0, self::TOP_LEVELS)], JSON_THROW_ON_ERROR);
        if ($yesBids === [] || $noBids === []) {
            return $base + ['status' => 'no_quote', 'reason' => 'BOOK_ONE_SIDED'];
        }
        $one = Decimal::from('1');
        $yesBid = Decimal::from($yesBids[0][0]);
        $yesAsk = $one->minus(Decimal::from($noBids[0][0]));
        if ($yesBid->compareTo($yesAsk) >= 0) {
            return $base + ['status' => 'no_quote', 'reason' => 'BOOK_CROSSED_OR_LOCKED'];
        }
        $mid = $yesBid->plus($yesAsk)->dividedBy(Decimal::from('2'), 5, RoundingMode::UNNECESSARY);
        $base += ['yes_bid' => (string) $yesBid->rounded(4, RoundingMode::UNNECESSARY),
            'yes_ask' => (string) $yesAsk->rounded(4, RoundingMode::UNNECESSARY), 'mid' => (string) $mid];
        if ($mid->compareTo(Decimal::from(self::LOW)) <= 0) {
            $side = 'no';
            $against = $yesBids; // NO is bought from resting YES bids at 1 - price
        } elseif ($mid->compareTo(Decimal::from(self::HIGH)) >= 0) {
            $side = 'yes';
            $against = $noBids;
        } else {
            return $base + ['status' => 'no_trade', 'reason' => 'MID_BETWEEN_CUTOFFS'];
        }
        $asks = array_map(fn ($l) => [$one->minus(Decimal::from($l[0])), Decimal::from($l[1])], $against);
        $price = $asks[0][0];
        $row = $base + ['side' => $side, 'price' => (string) $price->rounded(4, RoundingMode::UNNECESSARY),
            'top_quantity' => (string) $asks[0][1]->rounded(2, RoundingMode::UNNECESSARY),
            'fee_per_contract' => (string) self::fee($price, Decimal::from($multiplier))->rounded(12, RoundingMode::UNNECESSARY)];
        foreach (['10', '100'] as $size) {
            $fill = self::walk($asks, Decimal::from($size), Decimal::from($multiplier));
            $row += ["fill_{$size}_quantity" => $fill['quantity'], "fill_{$size}_avg_price" => $fill['avg_price'],
                "fill_{$size}_fee_per_contract" => $fill['fee_per_contract']];
        }
        if ($asks[0][1]->compareTo($one) < 0) {
            return $row + ['status' => 'no_fill', 'reason' => 'TOP_LEVEL_BELOW_ONE_CONTRACT'];
        }
        $rounded = app(KalshiFillFees::class)->evaluate([
            'model_version' => config('prediction_markets.kalshi_fee_model.version'),
            'rounding_version' => KalshiFillFees::ROUNDING_VERSION, 'taker_coefficient' => self::FEE_COEFFICIENT,
            'maker_coefficient' => '0', 'multiplier' => $multiplier,
        ], [['id' => 'l10', 'action' => 'buy', 'liquidity' => 'taker', 'price' => $row['price'], 'quantity' => '1']], '0.01');

        return $row + ['status' => 'trade', 'fee_rounded_single_fill' => $rounded['total_net_fee']];
    }

    public function settle(): array
    {
        $due = DB::table('pm_btc15m_paper_decisions as d')
            ->leftJoin('pm_btc15m_paper_settlements as s', 's.decision_id', '=', 'd.id')
            ->where('d.rule_version', self::RULE_VERSION)->where('d.status', 'trade')->whereNull('s.id')
            ->where('d.close_at', '<=', CarbonImmutable::now('UTC')->subSeconds(30))
            ->orderBy('d.close_at')->limit(self::SETTLE_BATCH)->select('d.*')->get();
        $count = 0;
        foreach ($due as $decision) {
            try {
                $read = $this->http->get('kalshi_btc15m_market', ['ticker' => $decision->ticker]);
            } catch (Throwable $e) {
                return ['status' => 'failed', 'reason' => self::reason($e), 'settled' => $count];
            }
            $m = $read['payload']['market'] ?? null;
            if (! is_array($m) || ($m['ticker'] ?? null) !== $decision->ticker
                || ! in_array($m['status'] ?? null, ['finalized', 'settled'], true)
                || ! in_array($m['result'] ?? null, ['yes', 'no'], true)) {
                continue; // not final yet; retried next run
            }
            $win = ($m['result'] === $decision->side) ? 1 : 0;
            $value = $m['expiration_value'] ?? null;
            $row = ['decision_id' => $decision->id, 'result' => $m['result'], 'win' => $win,
                'net_per_contract' => self::net($win, $decision->price, $decision->fee_per_contract),
                'net_10_per_contract' => self::net($win, $decision->fill_10_avg_price, $decision->fill_10_fee_per_contract),
                'net_100_per_contract' => self::net($win, $decision->fill_100_avg_price, $decision->fill_100_fee_per_contract),
                'expiration_value' => is_string($value) && strlen($value) <= 40 ? $value : null,
                'market_raw_hash' => $read['raw_hash'], 'retrieved_at' => $read['retrieved_at'],
                'created_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.uP')];
            $count += DB::table('pm_btc15m_paper_settlements')->insertOrIgnore($row);
        }

        return ['status' => 'complete', 'settled' => $count];
    }

    /** Running counts. The pre-registered verdict is taken only by research/kalshi/forward_l10_eval.py on the evaluation date. */
    public function report(): array
    {
        $rows = DB::table('pm_btc15m_paper_decisions')->where('rule_version', self::RULE_VERSION)->orderBy('close_at')->get();
        $settled = DB::table('pm_btc15m_paper_settlements as s')->join('pm_btc15m_paper_decisions as d', 'd.id', '=', 's.decision_id')
            ->where('d.rule_version', self::RULE_VERSION)->select('s.*', 'd.side')->get();
        $first = $rows->first()?->close_at;
        $last = $rows->last()?->close_at;
        $slots = $first === null ? 0 : intdiv(CarbonImmutable::parse($last)->getTimestamp() - CarbonImmutable::parse($first)->getTimestamp(), 900) + 1;
        $days = $first === null ? 0 : (int) CarbonImmutable::parse($first)->startOfDay()->diffInDays(CarbonImmutable::now('UTC')->startOfDay());
        $mean = function ($values) {
            $values = array_values(array_filter($values, fn ($v) => $v !== null));
            if ($values === []) {
                return null;
            }
            $sum = Decimal::from('0');
            foreach ($values as $v) {
                $sum = $sum->plus(Decimal::from((string) $v));
            }

            return (string) $sum->dividedBy(Decimal::from((string) count($values)), 8, RoundingMode::HALF_EVEN);
        };
        $sides = [];
        foreach (['no', 'yes'] as $side) {
            $group = $settled->where('side', $side);
            $sides[$side] = ['settled' => $group->count(), 'mean_net_per_contract' => $mean($group->pluck('net_per_contract')->all())];
        }

        return ['rule_version' => self::RULE_VERSION, 'first_close' => $first, 'last_close' => $last,
            'expected_market_slots' => $slots, 'recorded' => $rows->count(),
            'unrecorded_slots' => max(0, $slots - $rows->count()),
            'by_status' => $rows->countBy('status')->all(),
            'settled_trades' => $settled->count(), 'wins' => (int) $settled->sum('win'),
            'mean_net_per_contract' => $mean($settled->pluck('net_per_contract')->all()),
            'mean_net_10_per_contract' => $mean($settled->pluck('net_10_per_contract')->all()),
            'by_side' => $sides, 'days_since_first_capture' => $days,
            'evaluation_due' => $days >= 60 && $settled->count() >= 1000,
            'verdict' => 'not_taken_here', 'orders_placed' => 0, 'execution_authorized' => false];
    }

    /** Settled and unsettled rows for the offline evaluation script. */
    public function export(): array
    {
        return DB::table('pm_btc15m_paper_decisions as d')->leftJoin('pm_btc15m_paper_settlements as s', 's.decision_id', '=', 'd.id')
            ->where('d.rule_version', self::RULE_VERSION)->orderBy('d.close_at')
            ->select('d.ticker', 'd.close_at', 'd.status', 'd.reason', 'd.seconds_before_close', 'd.mid', 'd.side', 'd.price',
                'd.top_quantity', 'd.fee_per_contract', 'd.fill_10_quantity', 'd.fill_100_quantity', 's.result', 's.win',
                's.net_per_contract', 's.net_10_per_contract', 's.net_100_per_contract')
            ->get()->map(fn ($r) => (array) $r)->all();
    }

    /** Validated fixed-point levels, best (highest) bid first. */
    public static function levels(mixed $book): array
    {
        if (! is_array($book)) {
            throw new RuntimeException('Missing book.');
        }
        $out = [];
        foreach (['yes_dollars', 'no_dollars'] as $key) {
            $levels = $book[$key] ?? [];
            if (! is_array($levels) || ! array_is_list($levels) || count($levels) > self::MAX_LEVELS) {
                throw new RuntimeException('Unsupported depth response.');
            }
            $previous = Decimal::from('0');
            $side = [];
            foreach ($levels as $level) {
                if (! is_array($level) || ! array_is_list($level) || count($level) !== 2
                    || ! is_string($level[0]) || ! preg_match('/^0\.\d{1,4}$/D', $level[0])
                    || ! is_string($level[1]) || ! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $level[1])) {
                    throw new RuntimeException('Invalid fixed-point level.');
                }
                $price = Decimal::from($level[0]);
                if ($price->compareTo($previous) <= 0 || Decimal::from($level[1])->compareTo(Decimal::from('0')) <= 0) {
                    throw new RuntimeException('Invalid depth ordering or quantity.');
                }
                $side[] = [(string) $price->rounded(4, RoundingMode::UNNECESSARY), (string) Decimal::from($level[1])->rounded(2, RoundingMode::UNNECESSARY)];
                $previous = $price;
            }
            $out[] = array_reverse($side);
        }

        return $out;
    }

    /** Taker fee per contract: coefficient x multiplier x P x (1 - P), unrounded. */
    public static function fee(Decimal $price, Decimal $multiplier): Decimal
    {
        return Decimal::from(self::FEE_COEFFICIENT)->multipliedBy($multiplier)->multipliedBy($price)
            ->multipliedBy(Decimal::from('1')->minus($price));
    }

    /** Walk displayed ask levels up to $size contracts. */
    public static function walk(array $asks, Decimal $size, Decimal $multiplier): array
    {
        $zero = Decimal::from('0');
        $filled = $zero;
        $cost = $zero;
        $fees = $zero;
        foreach ($asks as [$price, $quantity]) {
            $left = $size->minus($filled);
            if ($left->compareTo($zero) <= 0) {
                break;
            }
            $take = $quantity->compareTo($left) < 0 ? $quantity : $left;
            $filled = $filled->plus($take);
            $cost = $cost->plus($price->multipliedBy($take));
            $fees = $fees->plus(self::fee($price, $multiplier)->multipliedBy($take));
        }
        if ($filled->compareTo($zero) === 0) {
            return ['quantity' => '0.00', 'avg_price' => null, 'fee_per_contract' => null];
        }

        return ['quantity' => (string) $filled->rounded(2, RoundingMode::UNNECESSARY),
            'avg_price' => (string) $cost->dividedBy($filled, 12, RoundingMode::HALF_EVEN),
            'fee_per_contract' => (string) $fees->dividedBy($filled, 12, RoundingMode::HALF_EVEN)];
    }

    private static function net(int $win, mixed $price, mixed $fee): ?string
    {
        if ($price === null || $fee === null) {
            return null;
        }

        return (string) Decimal::from((string) $win)->minus(Decimal::from((string) $price))
            ->minus(Decimal::from((string) $fee))->rounded(12, RoundingMode::HALF_EVEN);
    }

    private function exists(string $ticker): bool
    {
        return DB::table('pm_btc15m_paper_decisions')->where('rule_version', self::RULE_VERSION)->where('ticker', $ticker)->exists();
    }

    private function insert(string $ticker, CarbonImmutable $close, array $row): array
    {
        $row['retrieved_at'] = isset($row['retrieved_at']) ? CarbonImmutable::parse($row['retrieved_at'])->format('Y-m-d H:i:s.uP') : null;
        $inserted = DB::table('pm_btc15m_paper_decisions')->insertOrIgnore($row + ['rule_version' => self::RULE_VERSION,
            'ticker' => $ticker, 'close_at' => $close->format('Y-m-d H:i:s.uP'),
            'created_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.uP')]);

        return ['ticker' => $ticker, 'status' => $row['status'], 'reason' => $row['reason'] ?? null, 'inserted' => $inserted === 1];
    }

    private static function closeAt(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:(00|15|30|45):00Z$/D', $value)) {
            return null;
        }

        return CarbonImmutable::parse($value)->utc();
    }

    private static function secondsUntil(CarbonImmutable $close, CarbonImmutable $at): Decimal
    {
        $micro = ($close->getTimestamp() - $at->getTimestamp()) * 1000000 - (int) $at->format('u');

        return Decimal::from((string) $micro)->dividedBy(Decimal::from('1000000'), 6, RoundingMode::UNNECESSARY);
    }

    private static function reason(Throwable $e): string
    {
        return preg_match('/^PROVIDER_[A-Z_]+$/D', $e->getMessage()) ? $e->getMessage() : 'READ_FAILED';
    }
}
