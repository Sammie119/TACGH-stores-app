<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockCount extends Model
{
    public const DEPARTMENTS = [
        'stores' => 'Stores',
        'audit'  => 'Audit',
        'other'  => 'Other',
    ];

    public const CATEGORIES = [
        'saleable_stock'    => 'Saleable Stock',
        'office_stationery' => 'Office Stationery',
        'toiletries'        => 'Toiletries',
    ];

    protected $fillable = [
        'reference', 'stock_period_id', 'branch_id', 'officer_name', 'department',
        'department_other', 'stock_category', 'submission_token', 'edit_key_hash',
        'ip_address', 'user_agent', 'edited_at',
    ];

    protected $hidden = ['edit_key_hash', 'submission_token'];

    protected $casts = ['edited_at' => 'datetime'];

    public function stockPeriod() { return $this->belongsTo(StockPeriod::class); }
    public function branch()      { return $this->belongsTo(Branch::class); }
    public function items()       { return $this->hasMany(StockCountItem::class); }
    public function revisions()   { return $this->hasMany(StockCountRevision::class); }

    public function editKeyMatches(?string $key): bool
    {
        return $key !== null && $key !== '' && $this->edit_key_hash !== null
            && hash_equals($this->edit_key_hash, hash('sha256', $key));
    }

    public function getDepartmentLabelAttribute(): string
    {
        return $this->department === 'other'
            ? ($this->department_other ?: 'Other')
            : (self::DEPARTMENTS[$this->department] ?? $this->department);
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->stock_category] ?? $this->stock_category;
    }
}
