<?php

declare(strict_types=1);

namespace App\Services\Kalshi;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use RuntimeException;
use SensitiveParameter;

final class KalshiHistory
{
    public function collect(string $environment, #[SensitiveParameter] string $keyId, #[SensitiveParameter] string $pem,
        array $live, int $deadline): array
    {
        $transport = app(KalshiReadTransport::class);
        $cutoff = $transport->get($environment, $keyId, $pem, 'historical_cutoff');
        $this->validateCutoff($cutoff['body']);
        $data = [];
        $pages = [];
        // Read live settled positions before archived positions: the documented handoff goes in that direction.
        foreach (['settled_positions', 'historical_positions', 'historical_orders', 'historical_fills'] as $resource) {
            $rows = [];
            $cursor = '';
            $seen = [];
            $kind = match ($resource) {
                'historical_orders' => 'orders', 'historical_fills' => 'fills', default => 'positions'
            };
            $field = $kind === 'positions' ? 'market_positions' : $kind;
            for ($page = 0; ; $page++) {
                if ($page >= 10 || hrtime(true) >= $deadline) {
                    throw new RuntimeException('KALSHI_PAGINATION_BOUND_EXCEEDED');
                }
                $observation = $transport->get($environment, $keyId, $pem, $resource, $cursor);
                $body = $observation['body'];
                if (! is_array($body[$field] ?? null) || ! array_is_list($body[$field]) || count($body[$field]) > 100 || ! is_string($body['cursor'] ?? null)) {
                    throw new RuntimeException('KALSHI_HISTORY_CONTRACT_UNREVIEWED');
                }
                $pages[$resource][] = ['source_hash' => $observation['source_hash'], 'retrieved_at' => $observation['retrieved_at']];
                foreach ($body[$field] as $row) {
                    if (! is_array($row) || ! isset($row['exchange_index']) || ! preg_match('/^\d+$/D', (string) $row['exchange_index'])) {
                        throw new RuntimeException('KALSHI_SCOPE_MISMATCH');
                    }
                    if ((string) $row['exchange_index'] !== '0') {
                        continue;
                    }
                    $normalized = app(KalshiRecords::class)->row($kind, $row);
                    $identity = $normalized[match ($kind) {
                        'orders' => 'order_id', 'fills' => 'fill_id', default => 'ticker'
                    }];
                    if (isset($rows[$identity])) {
                        throw new RuntimeException('KALSHI_DUPLICATE_PAGE_RECORD');
                    }
                    $rows[$identity] = $normalized;
                }
                $cursor = $body['cursor'];
                if ($cursor === '') {
                    break;
                }
                if (strlen($cursor) > 2048 || isset($seen[$cursor])) {
                    throw new RuntimeException('KALSHI_REPEATED_CURSOR');
                }
                $seen[$cursor] = true;
            }
            ksort($rows);
            $data[$resource] = array_values($rows);
        }
        $positions = $this->merge($data['settled_positions'], $data['historical_positions'], 'ticker');
        $orders = $this->merge($live['orders'], $data['historical_orders'], 'order_id');
        $fills = $this->merge($live['fills'], $data['historical_fills'], 'fill_id');
        if (hrtime(true) >= $deadline) {
            throw new RuntimeException('KALSHI_COLLECTION_TIMEOUT');
        }
        $end = $transport->get($environment, $keyId, $pem, 'historical_cutoff');
        if ($cutoff['body'] !== $end['body']) {
            throw new RuntimeException('KALSHI_ARCHIVE_CUTOFF_CHANGED');
        }
        $users = array_unique(array_column($orders, 'user_id'));
        if (count($users) > 1) {
            throw new RuntimeException('KALSHI_ACCOUNT_IDENTITY_CONFLICT');
        }

        return ['version' => 'kalshi-history-v1', 'archive_pages_complete' => true,
            'handoff_uncertainty' => true, 'archived_settlement_details_available' => false,
            'other_subaccounts_and_exchanges_complete' => false, 'cutoff' => $cutoff, 'end_cutoff' => $end,
            'pages' => $pages, 'settled_positions' => $positions, 'orders' => $orders, 'fills' => $fills,
            'broker_user_id_observed' => $users ? reset($users) : null];
    }

    private function merge(array $live, array $archived, string $id): array
    {
        $rows = [];
        foreach ([...$live, ...$archived] as $row) {
            $key = $row[$id];
            if (isset($rows[$key])) {
                $old = $rows[$key];
                $new = $row;
                unset($old['source_at'], $new['source_at']);
                foreach ([$old, $new] as $i => $record) {
                    foreach ($record as $field => $value) {
                        if (str_ends_with($field, '_fp') || str_ends_with($field, '_dollars') || $field === 'fee_cost') {
                            $record[$field] = (string) BigDecimal::of($value)->stripTrailingZeros();
                        }
                    }
                    if ($i === 0) {
                        $old = $record;
                    } else {
                        $new = $record;
                    }
                }
                if ($old !== $new) {
                    throw new RuntimeException('KALSHI_HISTORY_OVERLAP_CONFLICT');
                }

                continue;
            }
            $rows[$key] = $row;
        }
        ksort($rows);

        return array_values($rows);
    }

    private function validateCutoff(array $body): void
    {
        foreach (['market_settled_ts', 'trades_created_ts', 'orders_updated_ts'] as $key) {
            $v = $body[$key] ?? null;
            if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|\+00:00)$/D', $v) || CarbonImmutable::parse($v)->isFuture()) {
                throw new RuntimeException('KALSHI_CUTOFF_CONTRACT_UNREVIEWED');
            }
        }
    }
}
