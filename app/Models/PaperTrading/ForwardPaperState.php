<?php

namespace App\Models\PaperTrading;

use Illuminate\Database\Eloquent\Model;

class ForwardPaperState extends Model
{
    protected $table = 'mcp_forward_paper_books';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['state' => 'encrypted:array', 'version' => 'integer'];
    }
}
