<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PredictionMarkets\ResearchEvidence;
use Illuminate\Console\Command;
use Throwable;

final class PredictionEvidenceCommand extends Command
{
    protected $signature = 'prediction:evidence {--fixture} {--bls} {--actor=} {--dry-run}';

    protected $description = 'Collect a current-vintage CPI research snapshot; no orders or account changes';

    public function handle(ResearchEvidence $evidence): int
    {
        if ((bool) $this->option('fixture') === (bool) $this->option('bls') || ! ctype_digit((string) $this->option('actor'))) {
            $this->error('Select exactly one of --fixture or --bls and an authorized --actor.');

            return self::FAILURE;
        }
        try {
            $actor = User::findOrFail($this->option('actor'));
            $this->line(json_encode($evidence->collect($actor, (bool) $this->option('fixture'), (bool) $this->option('dry-run')), JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Evidence collection refused; check access, configuration and source response.');

            return self::FAILURE;
        }
    }
}
