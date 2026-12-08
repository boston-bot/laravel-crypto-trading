<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Kalshi\KalshiStreamCapture;
use Illuminate\Console\Command;
use Throwable;

final class KalshiStreamCommand extends Command
{
    protected $signature = 'kalshi:stream {--actor=} {--connection=} {--request=} {--snapshot=*} {--dry-run} {--show : Read stored evidence only}';

    protected $description = 'Capture one bounded authenticated CPI stream; no order, schedule or trading eligibility';

    public function handle(KalshiStreamCapture $capture): int
    {
        try {
            foreach (['actor', 'connection'] as $key) {
                if (! preg_match('/^[1-9]\d{0,17}$/D', (string) $this->option($key))) {
                    throw new \RuntimeException('Explicit native stream identities required.');
                }
            }
            $ids = $this->option('snapshot');
            foreach ($ids as $id) {
                if (! is_string($id) || ! preg_match('/^[1-9]\d{0,17}$/D', $id)) {
                    throw new \RuntimeException('Invalid snapshot identity.');
                }
            }
            $actor = User::findOrFail($this->option('actor'));
            if ($this->option('show') && ($ids !== [] || $this->option('dry-run'))) {
                throw new \RuntimeException('Stored review cannot be combined with a capture.');
            }
            $result = $this->option('show')
                ? $capture->report($actor, (int) $this->option('connection'), (string) $this->option('request'))
                : $capture->capture($actor, (int) $this->option('connection'), (string) $this->option('request'), array_map('intval', $ids), (bool) $this->option('dry-run'));
            $this->line(json_encode(['status' => $result['status'], 'books' => count($result['capture']['books'] ?? []),
                'messages' => $result['capture']['message_count'] ?? 0, 'quote_source_at' => null,
                'eligible_for_paper' => false, 'execution_authorized' => false], JSON_THROW_ON_ERROR));

            return in_array($result['status'], ['complete', 'dry_run', 'disabled'], true) ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $this->error('Native stream capture refused. No order or account policy changed.');

            return self::FAILURE;
        }
    }
}
