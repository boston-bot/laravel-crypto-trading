<?php

namespace App\Models\PaperTrading;

use App\Models\Monitoring\ImmutableRecord;

class ForwardSignalCohort extends ImmutableRecord
{
    protected $table = 'mcp_forward_signal_cohorts';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['definition' => 'encrypted:array', 'started_at' => 'immutable_datetime'];
    }
}
