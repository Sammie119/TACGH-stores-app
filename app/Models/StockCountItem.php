<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockCountItem extends Model
{
    protected $fillable = ['stock_count_id', 'product_id', 'quantity_input', 'total_quantity'];

    protected $casts = ['total_quantity' => 'decimal:2'];

    public function stockCount() { return $this->belongsTo(StockCount::class); }
    public function product()    { return $this->belongsTo(Product::class); }
}
