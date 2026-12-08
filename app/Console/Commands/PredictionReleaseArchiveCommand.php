<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PredictionMarkets\CpiReleaseArchive;
use Illuminate\Console\Command;
use Throwable;

final class PredictionReleaseArchiveCommand extends Command
{
    protected $signature = 'prediction:release-archive {action : collect or show} {--actor=} {--request=} {--date=* : Explicit BLS release date YYYY-MM-DD, at most twelve} {--dry-run}';

    protected $description = 'Archive official BLS CPI release candidates; never qualifies historical availability or creates orders';

    public function handle(CpiReleaseArchive $archive): int
    {
        try {
            $action = $this->argument('action');
            if (! ctype_digit((string) $this->option('actor')) || ! is_string($this->option('request'))
                || ! in_array($action, ['collect', 'show'], true)
                || ($action === 'show' && ($this->option('date') !== [] || $this->option('dry-run')))) {
                throw new \RuntimeException('Explicit archive action required.');
            }
            $actor = User::findOrFail($this->option('actor'));
            $result = $action === 'show' ? $archive->show($actor, $this->option('request'))
                : $archive->collect($actor, $this->option('request'), $this->option('date'), (bool) $this->option('dry-run'));
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));

            return in_array($result['status'], ['completed', 'dry_run', 'pending_or_interrupted', 'disabled'], true) ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $this->error('CPI archive request refused; check actor, gates, dates and UUID. No orders or replay qualification changed.');

            return self::FAILURE;
        }
    }
}
