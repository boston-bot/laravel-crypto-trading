<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PredictionMarkets\MarketDataObservation;
use Illuminate\Console\Command;
use Throwable;

final class PredictionObserveCommand extends Command
{
    protected $signature = 'prediction:observe {--actor=} {--request=} {--snapshot=* : Owned CPI snapshot IDs} {--dry-run}';

    protected $description = 'Collect public CPI depth and series evidence only; real-market entries remain blocked';

    public function handle(MarketDataObservation $observation): int
    {
        try {
            $ids = $this->option('snapshot');
            if (! preg_match('/^[1-9]\d{0,17}$/D', (string) $this->option('actor')) || $ids === []) {
                throw new \RuntimeException('Invalid operator or snapshots.');
            }
            foreach ($ids as $id) {
                if (! is_string($id) || ! preg_match('/^[1-9]\d{0,17}$/D', $id)) {
                    throw new \RuntimeException('Invalid snapshot ID.');
                }
            }
            $result = $observation->collect(User::findOrFail($this->option('actor')), (string) $this->option('request'),
                array_map('intval', $ids), (bool) $this->option('dry-run'));
            // Counts and gates only; raw provider text and URLs are untrusted data, not console instructions.
            $this->line(json_encode(['status' => $result['status'], 'observations' => count($result['observations'] ?? []),
                'eligible_for_paper' => false, 'execution_authorized' => false,
                'block_reasons' => array_values(array_unique(array_merge(...array_map(fn ($row) => $row['reasons'], $result['observations'] ?? [])))),
                'quote_source_at' => null, 'book_retrieved_at' => $result['provenance']['books']['retrieved_at'] ?? null,
            ], JSON_THROW_ON_ERROR));

            return in_array($result['status'], ['completed', 'dry_run', 'disabled'], true) ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $this->error('Market-data observation refused. No order or account state changed.');

            return self::FAILURE;
        }
    }
}
