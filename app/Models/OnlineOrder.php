<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OnlineOrder extends Model
{
    protected $fillable = [
        'woo_order_id', 'woo_order_number', 'status', 'sale_id', 'paystack_reference',
        'customer_name', 'goods_total', 'delivery_total', 'fee_total', 'tax_total',
        'order_total', 'processed_returns', 'payload', 'paid_at', 'processed_at',
        'error', 'attempts',
    ];

    protected $casts = [
        'goods_total'       => 'decimal:2',
        'delivery_total'    => 'decimal:2',
        'fee_total'         => 'decimal:2',
        'tax_total'         => 'decimal:2',
        'order_total'       => 'decimal:2',
        'processed_returns' => 'array',
        'payload'           => 'array',
        'paid_at'           => 'datetime',
        'processed_at'      => 'datetime',
    ];

    public function sale() { return $this->belongsTo(Sale::class); }

    public function scopeWithErrors($query)
    {
        return $query->whereNotNull('error');
    }
}
