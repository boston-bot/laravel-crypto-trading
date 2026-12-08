<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PredictionMarkets\KalshiDocumentArchive;
use Illuminate\Console\Command;
use Throwable;

final class PredictionDocumentsCommand extends Command
{
    protected $signature = 'prediction:documents {--actor=} {--request=} {--resource=* : cpi_terms, fee_schedule or fee_rounding}
        {--cost-study= : Optional owned completed cost-study result ID} {--dry-run} {--show : Review retained evidence without network reads}';

    protected $description = 'Archive fixed public document bytes and bind an optional conditional cost study; no orders';

    public function handle(KalshiDocumentArchive $archive): int
    {
        try {
            if (! preg_match('/^[1-9]\d{0,17}$/D', (string) $this->option('actor'))
                || ($this->option('cost-study') !== null && ! preg_match('/^[1-9]\d{0,17}$/D', (string) $this->option('cost-study')))) {
                throw new \RuntimeException('Explicit identities required.');
            }
            $actor = User::findOrFail($this->option('actor'));
            if ($this->option('show') && ($this->option('resource') !== [] || $this->option('cost-study') !== null || $this->option('dry-run'))) {
                throw new \RuntimeException('Review cannot collect documents.');
            }
            $result = $this->option('show') ? $archive->show($actor, (string) $this->option('request'))
                : $archive->collect($actor, (string) $this->option('request'),
                    $this->option('resource'), $this->option('cost-study') === null ? null : (int) $this->option('cost-study'), (bool) $this->option('dry-run'));
            $this->line(json_encode(['status' => $result['status'], 'documents' => $result['documents'] ?? [],
                'binding' => $result['binding'] ?? null, 'eligible_for_paper' => false, 'execution_authorized' => false], JSON_THROW_ON_ERROR));

            return in_array($result['status'], ['completed', 'dry_run', 'disabled'], true) ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $this->error('Document archive refused. No trading state changed.');

            return self::FAILURE;
        }
    }
}
