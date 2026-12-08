<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Kalshi\KalshiFeeContext;
use Illuminate\Console\Command;
use Throwable;

final class KalshiFeeContextCommand extends Command
{
    protected $signature = 'kalshi:fee-context {action : prepare or show} {--actor=} {--connection=} {--request=}
        {--base=} {--decision=} {--observation=} {--binding=} {--changes=} {--dry-run}';

    protected $description = 'Prepare encrypted owner-confirmed direct-account research fee context; no applied policy or execution';

    public function handle(KalshiFeeContext $context): int
    {
        try {
            foreach (['actor', 'connection'] as $key) {
                if (! preg_match('/^[1-9]\d{0,17}$/D', (string) $this->option($key))) {
                    throw new \RuntimeException('Explicit identities required.');
                }
            }
            $actor = User::findOrFail($this->option('actor'));
            if ($this->argument('action') === 'show') {
                foreach (['base', 'decision', 'observation', 'binding', 'changes'] as $key) {
                    if ($this->option($key) !== null || $this->option('dry-run')) {
                        throw new \RuntimeException('Review cannot prepare context.');
                    }
                }
                $result = $context->show($actor, (int) $this->option('connection'), (string) $this->option('request'));
            } elseif ($this->argument('action') === 'prepare') {
                foreach (['decision', 'observation', 'changes'] as $key) {
                    if (! preg_match('/^[1-9]\d{0,17}$/D', (string) $this->option($key))) {
                        throw new \RuntimeException('Explicit evidence required.');
                    }
                }
                if (! preg_match('/^\d{1,9}$/D', (string) $this->option('base'))) {
                    throw new \RuntimeException('Explicit base version required.');
                }
                $result = $context->prepare($actor, (int) $this->option('connection'), (string) $this->option('request'),
                    (int) $this->option('base'), (int) $this->option('decision'), (int) $this->option('observation'),
                    (string) $this->option('binding'), (int) $this->option('changes'), (bool) $this->option('dry-run'));
            } else {
                throw new \RuntimeException('Unsupported context action.');
            }
            $this->line(json_encode(['status' => $result['status'], 'version' => $result['version'] ?? null,
                'execution_authorized' => false, 'eligible_for_paper' => false], JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Fee context refused. No policy or execution permission changed.');

            return self::FAILURE;
        }
    }
}
