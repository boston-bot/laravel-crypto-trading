<?php

declare(strict_types=1);

namespace App\Services\Kalshi;

use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use RuntimeException;
use SensitiveParameter;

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
                    $normalized = app(KalshiRecords::class)->row($resource, $row);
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
        $history = config('kalshi.history_reads_enabled') === true
            ? app(KalshiHistory::class)->collect($environment, $keyId, $pem, $data, $deadline) : null;
        if (hrtime(true) >= $deadline) {
            throw new RuntimeException('KALSHI_COLLECTION_TIMEOUT');
        }
        $endBalance = app(KalshiAccountRead::class)->balance($environment, $keyId, $pem);
        if (Decimal::from($balance['available_balance'])->compareTo(Decimal::from($endBalance['available_balance'])) !== 0
            || $balance['portfolio_value'] !== $endBalance['portfolio_value']) {
            throw new RuntimeException('KALSHI_BALANCE_CHANGED_DURING_COLLECTION');
        }

        return ['contract_version' => $history ? 'kalshi-primary-event0-read-v2' : 'kalshi-primary-event0-read-v1', 'environment' => $environment,
            'subaccount' => '0', 'exchange_index' => '0', 'started_at' => $started->toISOString(),
            'completed_at' => CarbonImmutable::now('UTC')->toISOString(), 'pages_complete' => true,
            'atomic_broker_snapshot' => false, 'execution_eligible' => false,
            'coverage' => 'unsettled_positions_and_recent_orders_fills_settlements_primary_event0',
            'archived_history_complete' => false, 'other_subaccounts_and_exchanges_complete' => false,
            'broker_user_id_observed' => array_key_first($users), 'pages' => $pages,
            'history' => $history, 'end_balance' => $endBalance, 'data' => $data];
    }
}
