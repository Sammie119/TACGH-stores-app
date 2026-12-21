<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockCountRevision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['stock_count_id', 'snapshot', 'ip_address', 'user_agent'];

    protected $casts = ['snapshot' => 'array'];

    public function stockCount() { return $this->belongsTo(StockCount::class); }
}
