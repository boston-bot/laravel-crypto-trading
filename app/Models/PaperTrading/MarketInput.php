<?php

namespace App\Models\PaperTrading;

use App\Jobs\ProcessForwardPaperInput;
use App\Models\Monitoring\ImmutableRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MarketInput extends ImmutableRecord
{
    protected static function booted(): void
    {
        parent::booted();
        static::created(function (self $input) {
            if ($input->origin === 'broker_read' && config('strategy_experiments.forward_paper_enabled')) {
                DB::afterCommit(function () use ($input) {
                    try {
                        ProcessForwardPaperInput::dispatch($input->id);
                    } catch (\Throwable) {
                        // Research delivery cannot invalidate an already-committed market read or block live execution.
                        Log::warning('forward_paper_enqueue_failed', ['input_id' => $input->id]);
                    }
                });
            }
        });
    }

    protected $table = 'mcp_paper_market_inputs';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'source_at' => 'immutable_datetime', 'retrieved_at' => 'immutable_datetime', 'recorded_at' => 'immutable_datetime'];
    }
}
