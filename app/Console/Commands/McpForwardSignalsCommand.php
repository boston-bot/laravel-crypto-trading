<?php

namespace App\Console\Commands;

use App\Models\McpConnection;
use App\Models\PaperTrading\ForwardSignalCohort;
use App\Models\User;
use App\Services\PaperTrading\Experiments\ForwardSignalCohorts;
use Illuminate\Console\Command;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class McpForwardSignalsCommand extends Command
{
    protected $signature = 'mcp:forward-signals {action=report : start, record or report} {--account= : Operator connection ID} {--request= : Explicit registration UUID} {--scheduled}';

    protected $description = 'Register/capture/report prospective paired entry observations; no portfolio, fills, orders or policy changes';

    public function handle(ForwardSignalCohorts $service): int
    {
        $action = $this->argument('action');
        $scheduled = $this->option('scheduled');
        if (! in_array($action, ['start', 'record', 'report'], true) || ($scheduled && ($action !== 'record' || $this->option('account') !== null)) ||
            (! $scheduled && (! is_string($this->option('account')) || ! ctype_digit($this->option('account'))))) {
            $this->error('Select start/record/report with --account, or record --scheduled.');

            return self::FAILURE;
        }
        if ($scheduled && ! config('strategy_experiments.forward_signals_enabled')) {
            return self::SUCCESS;
        }
        $connections = McpConnection::whereNotNull('bound_account_id')->whereIn('user_id', User::whereIn('email', config('mcp.operator_emails'))->select('id'))
            ->when($scheduled, fn ($q) => $q->whereIn('id', ForwardSignalCohort::select('mcp_connection_id')),
                fn ($q) => $q->whereKey($this->option('account')))->get();
        if (! $scheduled && $connections->count() !== 1) {
            $this->error('Select an operator-owned bound account.');

            return self::FAILURE;
        }
        $failed = false;
        foreach ($connections as $c) {
            try {
                $result = match ($action) {
                    'start' => ['cohort_id' => $service->start($c, $c->user_id, (string) $this->option('request'))->id],
                    'record' => $service->record($c, $c->user_id),
                    'report' => $service->report($c, $c->user_id),
                };
                $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            } catch (HttpException $e) {
                $failed = true;
                $this->error($e->getMessage());
            } catch (Throwable $e) {
                report($e);
                $failed = true;
                $this->error('Forward signal research unavailable. Check registration and stored evidence; no broker action was requested.');
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
