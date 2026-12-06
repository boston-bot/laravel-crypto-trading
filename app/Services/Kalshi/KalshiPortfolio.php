<?php

declare(strict_types=1);

namespace App\Services\Kalshi;

use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/** A complete paginated observation of a deliberately limited scope, never an execution input. */
final class KalshiPortfolio
{
    public function collect(string $environment, #[SensitiveParameter] string $keyId, #[SensitiveParameter] string $pem): array
    {
        $started = CarbonImmutable::now('UTC');
        $deadline = hrtime(true) + 30_000_000_000;
        $balance = app(KalshiAccountRead::class)->balance($environment, $keyId, $pem);
        $data = ['balance' => $balance];
        $pages = [];
        $users = [];
        foreach (['positions', 'orders', 'fills', 'settlements'] as $resource) {
            $cursor = '';
            $cursors = [];
            $rows = [];
            for ($page = 0; ; $page++) {
                if ($page >= 10 || hrtime(true) >= $deadline) {
                    throw new RuntimeException('KALSHI_PAGINATION_BOUND_EXCEEDED');
                }
                $result = app(KalshiReadTransport::class)->get($environment, $keyId, $pem, $resource, $cursor);
                $body = $result['body'];
                $field = $resource === 'positions' ? 'market_positions' : $resource;
                if (! is_array($body[$field] ?? null) || ! array_is_list($body[$field]) || count($body[$field]) > 100
                    || ! is_string($body['cursor'] ?? null) || strlen($body['cursor']) > 2048) {
                    throw new RuntimeException('KALSHI_PORTFOLIO_CONTRACT_UNREVIEWED');
                }
                // Event aggregates are redundant and may repeat across market pages. Do not infer balances from them.
                if ($resource === 'positions' && (! is_array($body['event_positions'] ?? null) || ! array_is_list($body['event_positions']))) {
                    throw new RuntimeException('KALSHI_PORTFOLIO_CONTRACT_UNREVIEWED');
                }
                $pages[$resource][] = ['source_hash' => $result['source_hash'], 'retrieved_at' => $result['retrieved_at']];
                foreach ($body[$field] as $row) {
                    // Settlements has no exchange filter. Retrieve all pages but retain shard 0 only.
                    if ($resource === 'settlements' && isset($row['exchange_index']) && (string) $row['exchange_index'] !== '0') {
                        continue;
                    }
                    $normalized = $this->row($resource, $row);
                    $id = $normalized[match ($resource) {
                        'positions' => 'ticker', 'orders' => 'order_id', 'fills' => 'fill_id', default => 'ticker'
                    }];
                    if (isset($rows[$id])) {
                        throw new RuntimeException('KALSHI_DUPLICATE_PAGE_RECORD');
                    }
                    $rows[$id] = $normalized;
                    if ($resource === 'orders') {
                        $users[$normalized['user_id']] = true;
                    }
                }
                $cursor = $body['cursor'];
                if ($cursor === '') {
                    break;
                }
                if (isset($cursors[$cursor])) {
                    throw new RuntimeException('KALSHI_REPEATED_CURSOR');
                }
                $cursors[$cursor] = true;
            }
            ksort($rows);
            $data[$resource] = array_values($rows);
        }
        if (count($users) > 1) {
            throw new RuntimeException('KALSHI_ACCOUNT_IDENTITY_CONFLICT');
        }
        if (hrtime(true) >= $deadline) {
            throw new RuntimeException('KALSHI_COLLECTION_TIMEOUT');
        }
        $endBalance = app(KalshiAccountRead::class)->balance($environment, $keyId, $pem);
        if (Decimal::from($balance['available_balance'])->compareTo(Decimal::from($endBalance['available_balance'])) !== 0
            || $balance['portfolio_value'] !== $endBalance['portfolio_value']) {
            throw new RuntimeException('KALSHI_BALANCE_CHANGED_DURING_COLLECTION');
        }

        return ['contract_version' => 'kalshi-primary-event0-read-v1', 'environment' => $environment,
            'subaccount' => '0', 'exchange_index' => '0', 'started_at' => $started->toISOString(),
            'completed_at' => CarbonImmutable::now('UTC')->toISOString(), 'pages_complete' => true,
            'atomic_broker_snapshot' => false, 'execution_eligible' => false,
            'coverage' => 'unsettled_positions_and_recent_orders_fills_settlements_primary_event0',
            'archived_history_complete' => false, 'other_subaccounts_and_exchanges_complete' => false,
            'broker_user_id_observed' => array_key_first($users), 'pages' => $pages,
            'end_balance' => $endBalance, 'data' => $data];
    }

    private function row(string $kind, mixed $row): array
    {
        if (! is_array($row) || array_is_list($row) || (string) ($row['exchange_index'] ?? '') !== '0'
            || (isset($row['subaccount_number']) && (string) $row['subaccount_number'] !== '0')) {
            throw new RuntimeException('KALSHI_SCOPE_MISMATCH');
        }
        $out = ['exchange_index' => '0'];
        $ids = match ($kind) {
            'positions' => ['ticker'], 'orders' => ['order_id', 'user_id', 'ticker'],
            'fills' => ['fill_id', 'order_id', 'ticker'], 'settlements' => ['ticker', 'event_ticker'],
        };
        foreach ($ids as $key) {
            if (! is_string($row[$key] ?? null) || ! preg_match('/^[a-zA-Z0-9_.:\-]{1,200}$/D', $row[$key])) {
                throw new RuntimeException('KALSHI_INVALID_RECORD_ID');
            }
            $out[$key] = $row[$key];
        }
        $decimals = match ($kind) {
            'positions' => ['position_fp', 'total_traded_dollars', 'market_exposure_dollars', 'realized_pnl_dollars', 'fees_paid_dollars'],
            'orders' => ['yes_price_dollars', 'no_price_dollars', 'fill_count_fp', 'remaining_count_fp', 'initial_count_fp',
                'taker_fill_cost_dollars', 'maker_fill_cost_dollars', 'taker_fees_dollars', 'maker_fees_dollars'],
            'fills' => ['count_fp', 'yes_price_dollars', 'no_price_dollars', 'fee_cost'],
            'settlements' => ['yes_count_fp', 'no_count_fp', 'yes_total_cost_dollars', 'no_total_cost_dollars', 'revenue_dollars', 'fee_cost'],
        };
        foreach ($decimals as $key) {
            $value = $row[$key] ?? null;
            $signed = in_array($key, ['position_fp', 'realized_pnl_dollars', 'fees_paid_dollars', 'taker_fees_dollars', 'maker_fees_dollars', 'fee_cost'], true);
            if (! is_string($value) || ! preg_match('/^-?\d{1,18}(?:\.\d{1,18})?$/D', $value)
                || (! $signed && Decimal::from($value)->compareTo(Decimal::from('0')) < 0)) {
                throw new RuntimeException('KALSHI_INVALID_DECIMAL');
            }
            $out[$key] = $value;
        }
        foreach (['yes_price_dollars', 'no_price_dollars'] as $key) {
            if (isset($out[$key]) && Decimal::from($out[$key])->compareTo(Decimal::from('1')) > 0) {
                throw new RuntimeException('KALSHI_INVALID_PRICE');
            }
        }
        if (in_array($kind, ['orders', 'fills'], true)) {
            foreach (['outcome_side' => ['yes', 'no'], 'book_side' => ['bid', 'ask']] as $key => $allowed) {
                if (! in_array($row[$key] ?? null, $allowed, true)) {
                    throw new RuntimeException('KALSHI_INVALID_ORDER_SIDE');
                }
                $out[$key] = $row[$key];
            }
        }
        if ($kind === 'orders') {
            if (! in_array($row['status'] ?? null, ['resting', 'canceled', 'executed'], true)
                || Decimal::from($out['fill_count_fp'])->plus(Decimal::from($out['remaining_count_fp']))->compareTo(Decimal::from($out['initial_count_fp'])) > 0) {
                throw new RuntimeException('KALSHI_INVALID_ORDER_STATE');
            }
            $out['status'] = $row['status'];
            $out['attribution'] = 'unattributed_broker_order';
        }
        if ($kind === 'fills' && Decimal::from($out['count_fp'])->compareTo(Decimal::from('0')) <= 0) {
            throw new RuntimeException('KALSHI_INVALID_FILL_QUANTITY');
        }
        if ($kind === 'settlements') {
            if (! in_array($row['market_result'] ?? null, ['yes', 'no', 'scalar', ''], true)) {
                throw new RuntimeException('KALSHI_INVALID_SETTLEMENT');
            }
            $out['market_result'] = $row['market_result'];
        }
        $time = match ($kind) {
            'positions' => 'last_updated_ts', 'orders' => 'last_update_time', 'fills' => 'created_time', default => 'settled_time'
        };
        $out['source_at'] = null;
        if (isset($row[$time])) {
            try {
                if (! is_string($row[$time]) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|\+00:00)$/D', $row[$time])) {
                    throw new RuntimeException('Invalid source time.');
                }
                $at = CarbonImmutable::parse($row[$time]);
                if ($at->isFuture()) {
                    throw new RuntimeException('Future source time.');
                }
                $out['source_at'] = $at->toISOString();
            } catch (Throwable) {
                throw new RuntimeException('KALSHI_INVALID_SOURCE_TIME');
            }
        }

        return $out;
    }
}
