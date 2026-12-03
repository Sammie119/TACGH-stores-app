<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class StockMovement extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'branch_id', 'product_id', 'user_id', 'type',
        'quantity', 'unit_cost', 'balance_after', 'reference_type',
        'reference_id', 'notes',
    ];

    protected $casts = [
        'quantity'      => 'decimal:2',
        'unit_cost'     => 'decimal:2',
        'balance_after' => 'decimal:2',
    ];

    public function branch()  { return $this->belongsTo(Branch::class); }
    public function product() { return $this->belongsTo(Product::class); }
    public function user()    { return $this->belongsTo(User::class); }

    // Helper to record a movement in one line from anywhere. Snapshots a cost
    // basis onto the row at the moment the movement happens — falling back to
    // the product's current cost_price when the caller doesn't have a more
    // precise figure (e.g. a PO's actual received unit_cost) — so later
    // valuation-as-of-a-date reports aren't retroactively distorted by cost
    // price changes that happen after this movement.
    public static function record(
        int $branchId, int $productId, int $userId,
        string $type, float $quantity, float $balanceAfter,
        string $referenceType = null, int $referenceId = null,
        string $notes = null, ?float $unitCost = null
    ): void {
        static::create([
            'branch_id'      => $branchId,
            'product_id'     => $productId,
            'user_id'        => $userId,
            'type'           => $type,
            'quantity'       => $quantity,
            'unit_cost'      => $unitCost ?? Product::where('id', $productId)->value('cost_price'),
            'balance_after'  => $balanceAfter,
            'reference_type' => $referenceType,
            'reference_id'   => $referenceId,
            'notes'          => $notes,
        ]);
    }
}
