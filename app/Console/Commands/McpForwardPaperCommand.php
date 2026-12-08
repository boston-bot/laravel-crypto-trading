<?php

namespace App\Console\Commands;

use App\Models\McpConnection;
use App\Models\PaperTrading\ForwardPaperTrial;
use App\Models\User;
use App\Services\PaperTrading\Experiments\ForwardPaperTrials;
use Illuminate\Console\Command;
use Throwable;

class McpForwardPaperCommand extends Command
{
    protected $signature = 'mcp:forward-paper {action=report : start, tick, report, verify or review} {--account= : Operator connection ID} {--request= : Registration/review UUID} {--scheduled}';

    protected $description = 'Independent baseline/candidate forward-paper books; never broker orders or live settings';

    public function handle(ForwardPaperTrials $service): int
    {
        $action = $this->argument('action');
        $scheduled = $this->option('scheduled');
        if (! in_array($action, ['start', 'tick', 'report', 'verify', 'review'], true) || ($scheduled && ($action !== 'tick' || $this->option('account') !== null)) ||
            (! $scheduled && (! is_string($this->option('account')) || ! ctype_digit($this->option('account'))))) {
            $this->error('Use start/tick/report --account, or tick --scheduled.');

            return self::FAILURE;
        }
        if ($scheduled && ! config('strategy_experiments.forward_paper_enabled')) {
            return self::SUCCESS;
        }
        $connections = McpConnection::whereNotNull('bound_account_id')->whereIn('user_id', User::whereIn('email', config('mcp.operator_emails'))->select('id'))
            ->when($scheduled, fn ($q) => $q->whereIn('id', ForwardPaperTrial::select('mcp_connection_id')), fn ($q) => $q->whereKey($this->option('account')))->get();
        if (! $scheduled && $connections->count() !== 1) {
            $this->error('Select an operator-owned bound account.');

            return self::FAILURE;
        }
        $failed = false;
        foreach ($connections as $c) {
            try {
                if ($action === 'tick' && $scheduled) {
                    $service->boundaryReads($c);
                }
                $result = match ($action) {
                    'start' => ['trial_id' => $service->start($c, $c->user_id, (string) $this->option('request'))->id],
                    'tick' => $service->tick($c, $c->user_id),
                    'report' => $service->report($c, $c->user_id),
                    'verify' => $service->verify($c, $c->user_id),
                    'review' => ['review_id' => $service->reviewContinuation($c, $c->user_id, (string) $this->option('request'))->id],
                };
                $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            } catch (Throwable $e) {
                report($e);
                $this->error('Forward paper trial unavailable; inspect its frozen versions, account and worker health. No broker order was requested.');
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
