<?php

namespace App\Models\PaperTrading;

use App\Models\Monitoring\ImmutableRecord;

class ForwardPaperReview extends ImmutableRecord
{
    protected $table = 'mcp_forward_paper_reviews';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'reviewed_at' => 'immutable_datetime'];
    }
}
