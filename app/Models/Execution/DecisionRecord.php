<?php

namespace App\Models\Execution;

use App\Models\Monitoring\ImmutableRecord;

class DecisionRecord extends ImmutableRecord
{
    protected $table = 'mcp_decision_records';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'occurred_at' => 'immutable_datetime', 'recorded_at' => 'immutable_datetime'];
    }
}
