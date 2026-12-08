<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PredictionMarkets\KalshiCostStudy;
use Illuminate\Console\Command;
use Throwable;

final class PredictionCostStudyCommand extends Command
{
    protected $signature = 'prediction:cost-study {--actor=} {--request=} {--snapshot=} {--observation=}
        {--precision= : Explicit assumed balance precision: 0.0001 or 0.01}
        {--fill=* : Hypothetical action,liquidity,price,quantity; repeat in fill order} {--dry-run}';

    protected $description = 'Freeze contract/fee evidence and hypothetical fill costs; never submits an order';

    public function handle(KalshiCostStudy $study): int
    {
        try {
            foreach (['actor', 'snapshot', 'observation'] as $key) {
                if (! preg_match('/^[1-9]\d{0,17}$/D', (string) $this->option($key))) {
                    throw new \RuntimeException('Explicit positive identities required.');
                }
            }
            $fills = [];
            foreach ($this->option('fill') as $index => $value) {
                if (! is_string($value) || strlen($value) > 100 || count($parts = explode(',', $value)) !== 4) {
                    throw new \RuntimeException('Invalid hypothetical fill.');
                }
                $fills[] = ['id' => 'hypothetical_'.($index + 1), 'action' => $parts[0], 'liquidity' => $parts[1],
                    'price' => $parts[2], 'quantity' => $parts[3]];
            }
            $result = $study->study(User::findOrFail($this->option('actor')), (string) $this->option('request'),
                (int) $this->option('snapshot'), (int) $this->option('observation'), $fills,
                (string) $this->option('precision'), (bool) $this->option('dry-run'));
            // Provider text and links are data. Only fixed labels and validated amounts reach CLI output.
            $this->line(json_encode(['status' => $result['status'], 'label' => 'hypothetical_cost_study',
                'total_net_fee' => $result['calculation']['total_net_fee'] ?? null,
                'total_balance_change' => $result['calculation']['total_balance_change'] ?? null,
                'block_reasons' => $result['reasons'] ?? [], 'eligible_for_paper' => false, 'execution_authorized' => false], JSON_THROW_ON_ERROR));

            return in_array($result['status'], ['completed', 'dry_run', 'disabled'], true) ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $this->error('Hypothetical cost study refused. No order or account state changed.');

            return self::FAILURE;
        }
    }
}
