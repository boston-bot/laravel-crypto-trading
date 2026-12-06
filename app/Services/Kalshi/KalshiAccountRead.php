<?php

declare(strict_types=1);

namespace App\Services\Kalshi;

use App\Support\Mcp\Decimal;
use Carbon\CarbonImmutable;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/** One fixed signed GET. No order, transfer, credential-generation or arbitrary URL/method surface. */
final class KalshiAccountRead
{
    public function balance(string $environment, #[SensitiveParameter] string $keyId, #[SensitiveParameter] string $pem): array
    {
        $observation = app(KalshiReadTransport::class)->get($environment, $keyId, $pem, 'balance');
        try {
            $body = $observation['body'];
            $cash = $this->money($body['balance_dollars'] ?? null);
            $portfolio = isset($body['portfolio_value_dollars']) ? $this->money($body['portfolio_value_dollars']) : null;
            if (! is_string($body['updated_ts'] ?? null) || ! preg_match('/^(?:0|\d{10})$/D', $body['updated_ts'])) {
                throw new RuntimeException('Invalid update timestamp.');
            }
            $received = CarbonImmutable::now('UTC');
            $source = $body['updated_ts'] === '0' ? null : CarbonImmutable::createFromTimestampUTC((int) $body['updated_ts']);
            if ($source?->gt($received)) {
                throw new RuntimeException('Future balance source time.');
            }
        } catch (Throwable) {
            throw new RuntimeException('KALSHI_BALANCE_CONTRACT_UNREVIEWED');
        }

        return ['environment' => $environment, 'subaccount' => '0', 'exchange_index' => '0', 'currency' => 'USD',
            'available_balance' => $cash, 'portfolio_value' => $portfolio,
            'source_at' => $source?->format('Y-m-d\TH:i:s\Z'), 'retrieved_at' => $received->format('Y-m-d\TH:i:s.u\Z'),
            'source_hash' => $observation['source_hash'], 'read_access_verified' => true,
            'broker_account_identity' => null, 'execution_authorization' => false, 'automated_trading_enabled' => false,
            'coverage' => 'primary_exchange_0_balance_only_not_complete_portfolio'];
    }

    private function money(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\d{1,18}(?:\.\d{1,18})?$/D', $value)
            || Decimal::from($value)->compareTo(Decimal::from('0')) < 0) {
            throw new RuntimeException('Invalid dollar amount.');
        }

        return $value;
    }
}
