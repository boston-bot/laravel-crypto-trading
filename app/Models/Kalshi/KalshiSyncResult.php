<?php

namespace App\Models\Kalshi;

use Illuminate\Database\Eloquent\Model;

final class KalshiSyncResult extends Model
{
    protected $table = 'kalshi_sync_results';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'recorded_at' => 'immutable_datetime'];
    }
}
