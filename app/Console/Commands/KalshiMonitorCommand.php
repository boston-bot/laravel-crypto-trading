<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Kalshi\KalshiDecisionHistory;
use App\Services\Kalshi\KalshiMonitoring;
use App\Services\Kalshi\KalshiPolicy;
use App\Services\Kalshi\KalshiPrivateFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Gate;
use Throwable;

final class KalshiMonitorCommand extends Command
{
    protected $signature = 'kalshi:monitor {action : bind|sync|status|disconnect|note|prepare-policy} {--actor=} {--connection=} {--request=} {--environment=} {--key-id-file=} {--private-key-file=} {--note-file=} {--policy-file=} {--base=} {--decision=}';

    protected $description = 'Explicit encrypted Kalshi binding and read-only primary event portfolio observations; no trading';

    public function handle(KalshiMonitoring $monitor, KalshiPrivateFile $files): int
    {
        try {
            abort_unless(ctype_digit((string) $this->option('actor')), 422);
            $actor = User::findOrFail($this->option('actor'));
            Gate::forUser($actor)->authorize('operate-finances');
            $action = $this->argument('action');
            abort_unless(in_array($action, ['bind', 'sync', 'status', 'disconnect', 'note', 'prepare-policy'], true), 422);
            if ($action === 'bind') {
                abort_unless(config('kalshi.account_reads_enabled') === true && in_array($this->option('environment'), ['demo', 'production'], true), 422);
                $c = $monitor->bind($actor, $this->option('environment'), trim($files->read($this->option('key-id-file'))), $files->read($this->option('private-key-file')));
                $this->line(json_encode(['connection_id' => $c->id, 'state' => $c->state, 'automated_trading_enabled' => false], JSON_THROW_ON_ERROR));

                return self::SUCCESS;
            }
            abort_unless(ctype_digit((string) $this->option('connection')), 422);
            $id = (int) $this->option('connection');
            if ($action === 'prepare-policy') {
                abort_unless(ctype_digit((string) $this->option('base')) && ctype_digit((string) $this->option('decision')), 422);
                $limits = json_decode($files->read($this->option('policy-file')), true, 32, JSON_THROW_ON_ERROR);
                $policy = app(KalshiPolicy::class)->prepare($actor, $id, (string) $this->option('request'),
                    (int) $this->option('base'), (int) $this->option('decision'), $limits);
                $this->line(json_encode(['policy_id' => $policy['id'], 'version' => $policy['version'], 'status' => 'prepared_only', 'execution_authorized' => false], JSON_THROW_ON_ERROR));

                return self::SUCCESS;
            }
            if ($action === 'note') {
                $payload = json_decode($files->read($this->option('note-file')), true, 32, JSON_THROW_ON_ERROR);
                $record = app(KalshiDecisionHistory::class)->record($actor, $id, (string) $this->option('request'), $payload);
                $this->line(json_encode(['decision_record_id' => $record, 'execution_effect' => 'none'], JSON_THROW_ON_ERROR));

                return self::SUCCESS;
            }
            if ($action === 'disconnect') {
                $monitor->disconnect($actor, $id);
                $this->info('Disconnected locally and erased stored credentials. No broker key was revoked.');

                return self::SUCCESS;
            }
            $report = $action === 'sync' ? $monitor->sync($actor, $id, (string) $this->option('request')) : $monitor->report($actor, $id);
            $this->line(json_encode($report, JSON_THROW_ON_ERROR));

            return $action === 'sync' && $report['latest_status'] !== 'complete' ? self::FAILURE : self::SUCCESS;
        } catch (Throwable) {
            $this->error('Kalshi monitoring refused. Verify existing operator, action, connection, request UUID, environment and private files. No trading was enabled.');

            return self::FAILURE;
        }
    }
}
