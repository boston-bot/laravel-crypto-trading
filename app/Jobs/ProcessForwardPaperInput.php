<?php

namespace App\Jobs;

use App\Models\McpConnection;
use App\Models\Operations\ComponentStatus;
use App\Models\PaperTrading\MarketInput;
use App\Services\PaperTrading\Experiments\ForwardPaperTrials;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ProcessForwardPaperInput implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $inputId)
    {
        $this->onConnection('mcp_forward_paper')->onQueue('forward-paper')->afterCommit();
    }

    public function handle(ForwardPaperTrials $trials): void
    {
        if (! config('strategy_experiments.forward_paper_enabled')) {
            return;
        }
        $input = MarketInput::findOrFail($this->inputId);
        $c = McpConnection::findOrFail($input->mcp_connection_id);
        try {
            $trials->tick($c, $c->user_id, $input->id);
            ComponentStatus::record('forward-paper:'.$c->id, 'processed', ['input_id' => $input->id]);
        } catch (HttpException $e) {
            if ($e->getStatusCode() !== 409) {
                throw $e;
            }
            // Version/integrity stops are operator-visible, not thousands of automatic failed-job retries.
            ComponentStatus::record('forward-paper:'.$c->id, 'blocked', ['reason' => 'trial_version_or_integrity_review_required']);
        }
    }
}
