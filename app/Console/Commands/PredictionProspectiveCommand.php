<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PredictionMarkets\ProspectiveResearch;
use Illuminate\Console\Command;
use Throwable;

final class PredictionProspectiveCommand extends Command
{
    protected $signature = 'prediction:prospective {action : register, capture, retrospective, or show}
        {--actor=} {--request=} {--connection=} {--decision=} {--accept-provisional}
        {--study=} {--snapshot=} {--evidence=} {--original=} {--note=} {--source-at=} {--dry-run}';

    protected $description = 'Record provisional prospective research and separate later reviews; never creates orders';

    public function handle(ProspectiveResearch $research): int
    {
        try {
            if (! ctype_digit((string) $this->option('actor')) || ! is_string($this->option('request'))) {
                throw new \RuntimeException('Actor and request required.');
            }
            $actor = User::findOrFail($this->option('actor'));
            $request = $this->option('request');
            $dry = (bool) $this->option('dry-run');
            $action = $this->argument('action');
            $allowed = match ($action) {
                'register' => ['connection', 'decision', 'accept-provisional', 'dry-run'],
                'capture' => ['study', 'snapshot', 'evidence', 'dry-run'],
                'retrospective' => ['original', 'note', 'source-at', 'dry-run'],
                'show' => [],
                default => throw new \RuntimeException('Unsupported action.'),
            };
            foreach (['connection', 'decision', 'accept-provisional', 'study', 'snapshot', 'evidence', 'original', 'note', 'source-at', 'dry-run'] as $option) {
                if (! in_array($option, $allowed, true) && ! in_array($this->option($option), [null, false], true)) {
                    throw new \RuntimeException('Option does not apply to action.');
                }
            }
            $result = match ($action) {
                'register' => $research->register($actor, $request, $this->id('connection'), $this->id('decision'), (bool) $this->option('accept-provisional'), $dry),
                'capture' => $research->capture($actor, $request, (string) $this->option('study'), $this->id('snapshot'),
                    $this->option('evidence') === null ? null : $this->id('evidence'), $dry),
                'retrospective' => $research->retrospective($actor, $request, (string) $this->option('original'), (string) $this->option('note'), $this->option('source-at'), $dry),
                'show' => $research->show($actor, $request),
                default => throw new \RuntimeException('Unsupported action.'),
            };
            // Private retrospective prose and full source packets are retained, not dumped to the terminal.
            $this->line(json_encode(['status' => $result['status'], 'request_id' => $request, 'operation' => $result['operation'] ?? null,
                'record_fingerprint' => $result['record_fingerprint'] ?? null, 'registered_at' => $result['registered_at'] ?? null,
                'forecast_status' => $result['projection']['status'] ?? null, 'p_yes' => $result['projection']['forecast']['p_yes'] ?? null,
                'original_fingerprint' => $result['inputs']['original_fingerprint'] ?? null,
                'qualification_verified' => false, 'execution_authorized' => false], JSON_THROW_ON_ERROR));

            return ($result['status'] ?? null) === 'rejected' ? self::FAILURE : self::SUCCESS;
        } catch (Throwable) {
            $this->error('Provisional research refused. Check ownership, gates, source identities and request inputs.');

            return self::FAILURE;
        }
    }

    private function id(string $option): int
    {
        if (! ctype_digit((string) $this->option($option)) || (int) $this->option($option) < 1) {
            throw new \RuntimeException('Positive identity required.');
        }

        return (int) $this->option($option);
    }
}
