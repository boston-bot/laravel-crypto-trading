<?php

namespace App\Models\Kalshi;

use Illuminate\Database\Eloquent\Model;

final class KalshiConnection extends Model
{
    protected $table = 'kalshi_connections';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['credentials', 'broker_user_id', 'scope'];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'broker_user_id' => 'encrypted', 'created_at' => 'immutable_datetime'];
    }
}
