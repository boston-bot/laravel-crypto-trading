<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PredictionMarkets\ResearchEvaluation;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

final class PredictionEvaluateCommand extends Command
{
    protected $signature = 'prediction:evaluate {--actor=} {--snapshot=} {--as-of= : Exact UTC research cutoff} {--dry-run}';

    protected $description = 'Evaluate stored CPI evidence only; never creates paper or live orders';

    public function handle(ResearchEvaluation $evaluation): int
    {
        if (! ctype_digit((string) $this->option('actor')) || ! ctype_digit((string) $this->option('snapshot'))
            || ($this->option('as-of') !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $this->option('as-of')))) {
            $this->error('Authorized --actor, --snapshot and valid optional UTC --as-of required.');

            return self::FAILURE;
        }
        try {
            $asOf = $this->option('as-of') === null ? CarbonImmutable::now('UTC') : CarbonImmutable::parse($this->option('as-of'));
            if ($this->option('as-of') !== null && $asOf->format('Y-m-d\TH:i:s\Z') !== $this->option('as-of')) {
                throw new \RuntimeException('Invalid cutoff.');
            }
            $result = $evaluation->evaluate(User::findOrFail($this->option('actor')), (int) $this->option('snapshot'), $asOf, (bool) $this->option('dry-run'));
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Research evaluation refused; no order or account state was changed.');

            return self::FAILURE;
        }
    }
}
