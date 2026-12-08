<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PredictionMarkets\FixturePaper;
use App\Services\PredictionMarkets\FixturePaperDemo;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

final class PredictionPaperCommand extends Command
{
    protected $signature = 'prediction:paper {action : demo|status|pause|reconcile|expire|settle} {--fixture} {--actor=} {--account=} {--request=} {--scenario=} {--outcome-version=} {--outcome=}';

    protected $description = 'Isolated synthetic paper demonstration, reporting and recovery; no real-market execution';

    public function handle(FixturePaper $paper, FixturePaperDemo $demo): int
    {
        try {
            if (! ctype_digit((string) $this->option('actor'))) {
                throw new \RuntimeException('Operator required.');
            }
            $actor = User::findOrFail($this->option('actor'));
            $action = $this->argument('action');
            if ($action === 'demo') {
                if (! $this->option('fixture') || ! is_string($this->option('request'))) {
                    throw new \RuntimeException('Explicit fixture and request UUID required.');
                }
                $result = $demo->run($actor, $this->option('request'));
            } else {
                if (! ctype_digit((string) $this->option('account'))) {
                    throw new \RuntimeException('Account required.');
                }
                $account = (int) $this->option('account');
                $at = CarbonImmutable::now('UTC');
                $result = match ($action) {
                    'status' => $paper->report($actor, $account, $at),
                    'pause' => $paper->pause($actor, $account, $at),
                    'reconcile' => $paper->reconcile($actor, $account, $at),
                    'expire' => $paper->expire($actor, $account, $at),
                    'settle' => $this->option('fixture') && ctype_digit((string) $this->option('outcome-version'))
                        ? $paper->settle($actor, $account, (string) $this->option('scenario'), (int) $this->option('outcome-version'), (string) $this->option('outcome'), $at)
                        : throw new \RuntimeException('Explicit synthetic settlement required.'),
                    default => throw new \RuntimeException('Unknown paper action.'),
                };
            }
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Synthetic paper action refused. Verify operator, account, feature gates, request identity and fixture terms.');

            return self::FAILURE;
        }
    }
}
