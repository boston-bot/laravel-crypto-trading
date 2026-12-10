<?php

namespace App\Console\Commands;

use App\Services\PredictionMarkets\KalshiBtc15mPaper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

final class KalshiBtc15mPaperCommand extends Command
{
    protected $signature = 'kalshi:btc15m-paper {action : run|report|export}';

    protected $description = 'Forward paper capture of the pre-registered KXBTC15M L10 rule from public order books; never places an order';

    public function handle(KalshiBtc15mPaper $paper): int
    {
        $action = $this->argument('action');
        if ($action === 'run') {
            $result = $paper->run();
            $this->line(json_encode(['at' => now()->utc()->format('Y-m-d\TH:i:s.u\Z')] + $result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

            return in_array($result['status'], ['complete', 'disabled'], true) ? self::SUCCESS : self::FAILURE;
        }
        if ($action === 'report') {
            $this->line(json_encode($paper->report(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }
        if ($action === 'export') {
            // Fixed private path; read by research/kalshi/forward_l10_eval.py.
            $path = 'research/kalshi/forward-l10-export.json';
            Storage::disk('local')->put($path, json_encode($paper->export(), JSON_THROW_ON_ERROR));
            $this->line(Storage::disk('local')->path($path));

            return self::SUCCESS;
        }
        $this->error('Unknown action. Use run, report or export.');

        return self::FAILURE;
    }
}
