<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PredictionMarkets\PredictionReplay;
use Illuminate\Console\Command;
use Throwable;

final class PredictionReplayCommand extends Command
{
    protected $signature = 'prediction:replay {action : register, development, holdout, robustness, or show} {--actor=} {--request=} {--fixture} {--calibration-fixture : Larger synthetic fixture, registration only} {--dry-run}';

    protected $description = 'Freeze and score a synthetic CPI vintage experiment; no orders or historical P&L';

    public function handle(PredictionReplay $replay): int
    {
        try {
            $action = $this->argument('action');
            if (! ctype_digit((string) $this->option('actor')) || ! is_string($this->option('request'))
                || ! in_array($action, ['register', 'development', 'holdout', 'robustness', 'show'], true)
                || ($action !== 'register' && $this->option('calibration-fixture'))
                || ($action !== 'show' && ! $this->option('fixture')) || ($action === 'show' && $this->option('dry-run'))) {
                throw new \RuntimeException('Explicit fixture experiment required.');
            }
            $actor = User::findOrFail($this->option('actor'));
            $id = $this->option('request');
            $result = match ($action) {
                'register' => $replay->register($actor, $id, (bool) $this->option('dry-run'), (bool) $this->option('calibration-fixture')),
                'show' => $replay->review($actor, $id),
                'robustness' => $replay->robustness($actor, $id, (bool) $this->option('dry-run')),
                default => $replay->run($actor, $id, $action, (bool) $this->option('dry-run')),
            };
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Fixture replay refused. Check actor, gates, UUID, phase order and frozen method integrity.');

            return self::FAILURE;
        }
    }
}
