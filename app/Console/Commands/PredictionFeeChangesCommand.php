<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PredictionMarkets\KalshiFeeChangeStudy;
use Illuminate\Console\Command;
use Throwable;

final class PredictionFeeChangesCommand extends Command
{
    protected $signature = 'prediction:fee-changes {--actor=} {--request=} {--cost-study=} {--through= : Explicit future UTC timestamp, at most 31 days}
        {--dry-run} {--show : Review stored evidence without HTTP}';

    protected $description = 'Freeze reported CPI fee changes and metadata drift against a cost study; never places orders';

    public function handle(KalshiFeeChangeStudy $study): int
    {
        try {
            if (! preg_match('/^[1-9]\d{0,17}$/D', (string) $this->option('actor'))) {
                throw new \RuntimeException('Explicit actor required.');
            }
            $actor = User::findOrFail($this->option('actor'));
            if ($this->option('show')) {
                if ($this->option('cost-study') !== null || $this->option('through') !== null || $this->option('dry-run')) {
                    throw new \RuntimeException('Review cannot collect evidence.');
                }
                $result = $study->show($actor, (string) $this->option('request'));
            } else {
                if (! preg_match('/^[1-9]\d{0,17}$/D', (string) $this->option('cost-study'))) {
                    throw new \RuntimeException('Explicit cost study required.');
                }
                $result = $study->study($actor, (string) $this->option('request'), (int) $this->option('cost-study'),
                    (string) $this->option('through'), (bool) $this->option('dry-run'));
            }
            // Never print provider text, identifiers or cursors as terminal instructions.
            $this->line(json_encode(['status' => $result['status'], 'current_metadata_matches_study' => $result['current_metadata_matches_study'] ?? null,
                'reported_changes_in_window' => $result['reported_changes_in_window'] ?? null, 'reasons' => $result['reasons'] ?? [],
                'eligible_for_paper' => false, 'execution_authorized' => false], JSON_THROW_ON_ERROR));

            return in_array($result['status'], ['completed', 'dry_run', 'disabled'], true) ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $this->error('Fee-change study refused. No trading state changed.');

            return self::FAILURE;
        }
    }
}
