<?php

namespace App\Console\Commands;

use App\Services\Kalshi\KalshiReconciliation;
use Illuminate\Console\Command;
use Throwable;

final class KalshiReconcileCommand extends Command
{
    protected $signature = 'kalshi:reconcile {--once}';

    protected $description = 'One present-time scheduled Kalshi read slot; counts only, no trading';

    public function handle(KalshiReconciliation $reconciliation): int
    {
        if (! $this->option('once')) {
            $this->error('Use --once.');

            return self::FAILURE;
        }
        try {
            $counts = $reconciliation->tick();
            $this->line(json_encode($counts, JSON_THROW_ON_ERROR));

            return $counts['unavailable'] === 0 ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $this->error('Kalshi reconciliation unavailable. No financial mutation.');

            return self::FAILURE;
        }
    }
}
