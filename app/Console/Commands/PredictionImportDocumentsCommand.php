<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PredictionMarkets\KalshiLocalDocumentArchive;
use App\Services\PredictionMarkets\KalshiLocalDocumentBinding;
use Illuminate\Console\Command;
use Throwable;

final class PredictionImportDocumentsCommand extends Command
{
    protected $signature = 'prediction:import-documents {action : import, bind, show-import or show-binding}
        {--actor=} {--request=} {--file=* : Explicit resource=/absolute/path; repeat per file}
        {--import=} {--cost-study=} {--dry-run}';

    protected $description = 'Archive operator-supplied public files and bind stored evidence without qualifying entries';

    public function handle(KalshiLocalDocumentArchive $archive, KalshiLocalDocumentBinding $binding): int
    {
        try {
            if (! preg_match('/^[1-9]\d{0,17}$/D', (string) $this->option('actor'))) {
                throw new \RuntimeException('Explicit actor required.');
            }
            $actor = User::findOrFail($this->option('actor'));
            $action = $this->argument('action');
            if ($action === 'import') {
                if ($this->option('import') !== null || $this->option('cost-study') !== null) {
                    throw new \RuntimeException('Import cannot bind a study.');
                }
                $files = [];
                foreach ($this->option('file') as $argument) {
                    $parts = explode('=', $argument, 2);
                    if (count($parts) !== 2 || isset($files[$parts[0]])) {
                        throw new \RuntimeException('Unique resources required.');
                    }
                    $files[$parts[0]] = $parts[1];
                }
                $result = $archive->import($actor, (string) $this->option('request'), $files, (bool) $this->option('dry-run'));
            } elseif ($action === 'bind') {
                if ($this->option('file') !== [] || ! preg_match('/^[1-9]\d{0,17}$/D', (string) $this->option('cost-study'))) {
                    throw new \RuntimeException('Binding needs stored identities only.');
                }
                $result = $binding->bind($actor, (string) $this->option('request'), (string) $this->option('import'),
                    (int) $this->option('cost-study'), (bool) $this->option('dry-run'));
            } elseif (in_array($action, ['show-import', 'show-binding'], true)) {
                if ($this->option('file') !== [] || $this->option('import') !== null || $this->option('cost-study') !== null || $this->option('dry-run')) {
                    throw new \RuntimeException('Review cannot collect evidence.');
                }
                $result = ($action === 'show-import' ? $archive : $binding)->show($actor, (string) $this->option('request'));
            } else {
                throw new \RuntimeException('Unsupported document action.');
            }
            // Provider text, CSV cells and local paths never reach terminal output.
            $this->line(json_encode(['status' => $result['status'], 'document_count' => isset($result['documents']) ? count($result['documents']) : null,
                'reviewed_core_bytes_present' => $result['reviewed_core_bytes_present'] ?? null,
                'fee_profile_matches_conditional_model' => $result['fee_profile_matches_conditional_model'] ?? null,
                'reasons' => $result['reasons'] ?? [], 'eligible_for_paper' => false, 'execution_authorized' => false], JSON_THROW_ON_ERROR));

            return in_array($result['status'], ['completed', 'dry_run', 'disabled'], true) ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $this->error('Local document action refused. No trading state changed.');

            return self::FAILURE;
        }
    }
}
