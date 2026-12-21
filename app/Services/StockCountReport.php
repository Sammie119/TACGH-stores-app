<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\StockPeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Builds the stock count report: quantities per product for a stock period,
 * department, optional location and category, for one officer or all officers
 * (one column per officer plus a total).
 *
 * Shared by the report page, print view, PDF and Excel export.
 */
class StockCountReport
{
    public const DEPARTMENT_PERMISSIONS = [
        'stores' => 'view stores stock counts',
        'audit'  => 'view audit stock counts',
    ];

    public function __construct(
        public readonly StockPeriod $period,
        public readonly string $department,
        public readonly ?Branch $branch = null,
        public readonly ?string $category = null,
        public readonly ?string $officer = null,   // null = all officers
    ) {}

    /**
     * Departments the user may report on. Stores and Audit each need their own
     * permission; "Other" is open to anyone who holds either.
     */
    public static function allowedDepartments(User $user): array
    {
        $allowed = [];
        foreach (self::DEPARTMENT_PERMISSIONS as $department => $permission) {
            if ($user->can($permission)) {
                $allowed[] = $department;
            }
        }
        if ($allowed) {
            $allowed[] = 'other';
        }

        return $allowed;
    }

    /** Officer names available for the current filters (ignores the officer filter itself). */
    public function officerNames(): Collection
    {
        return $this->countsQuery(false)
            ->select('officer_name')
            ->distinct()
            ->orderBy('officer_name')
            ->pluck('officer_name')
            ->unique(fn ($name) => mb_strtolower(trim($name)))
            ->values();
    }

    public function build(): array
    {
        $countIds = $this->countsQuery(true)->pluck('id');

        // Sum per product per officer. MySQL's case-insensitive collation merges "kofi" and "Kofi".
        $sums = StockCountItem::query()
            ->join('stock_counts', 'stock_counts.id', '=', 'stock_count_items.stock_count_id')
            ->whereIn('stock_count_items.stock_count_id', $countIds)
            ->groupBy('stock_count_items.product_id', 'stock_counts.officer_name')
            ->selectRaw('stock_count_items.product_id, stock_counts.officer_name, SUM(stock_count_items.total_quantity) AS qty')
            ->get();

        $officers = $sums->pluck('officer_name')
            ->unique(fn ($name) => mb_strtolower(trim($name)))
            ->sort(fn ($a, $b) => strcasecmp($a, $b))
            ->values();
        $officerKey = fn (string $name) => mb_strtolower(trim($name));

        $products = Product::withTrashed()
            ->whereIn('id', $sums->pluck('product_id')->unique())
            ->get(['id', 'name', 'sku', 'unit'])
            ->keyBy('id');

        $rows = $sums->groupBy('product_id')->map(function (Collection $group, $productId) use ($products, $officers, $officerKey) {
            $byOfficer = [];
            foreach ($officers as $name) {
                $byOfficer[$officerKey($name)] = 0.0;
            }
            foreach ($group as $line) {
                $byOfficer[$officerKey($line->officer_name)] += (float) $line->qty;
            }
            $product = $products->get($productId);

            return [
                'product_id' => (int) $productId,
                'name'       => $product?->name ?? 'Unknown product #' . $productId,
                'sku'        => $product?->sku,
                'unit'       => $product?->unit,
                'quantities' => array_values($byOfficer),
                'total'      => array_sum($byOfficer),
            ];
        })->sortBy(fn ($row) => mb_strtolower($row['name']))->values();

        $columnTotals = [];
        foreach ($officers as $i => $_) {
            $columnTotals[$i] = $rows->sum(fn ($row) => $row['quantities'][$i]);
        }

        $counts = StockCount::whereIn('id', $countIds)->get(['id', 'department', 'department_other']);

        return [
            'allOfficers'  => $this->officer === null,
            'officers'     => $officers->all(),
            'rows'         => $rows->all(),
            'columnTotals' => $columnTotals,
            'grandTotal'   => $rows->sum('total'),
            'summary'      => [
                'submissions' => $counts->count(),
                'officers'    => $officers->count(),
                'products'    => $rows->count(),
            ],
            // For "Other", list the department names officers typed in.
            'otherDepartments' => $this->department === 'other'
                ? $counts->pluck('department_other')->filter()->unique(fn ($d) => mb_strtolower(trim($d)))->sort()->values()->all()
                : [],
            'filters' => $this->describeFilters(),
        ];
    }

    /** Human-readable filter labels for headings and exports. */
    public function describeFilters(): array
    {
        return [
            'period'     => $this->period->name . ' (' . $this->period->label . ')',
            'department' => StockCount::DEPARTMENTS[$this->department] ?? $this->department,
            'location'   => $this->branch?->name ?? 'All locations',
            'category'   => $this->category ? (StockCount::CATEGORIES[$this->category] ?? $this->category) : 'All categories',
            'officer'    => $this->officer ?? 'All officers',
        ];
    }

    private function countsQuery(bool $withOfficer): Builder
    {
        return StockCount::query()
            ->where('stock_period_id', $this->period->id)
            ->where('department', $this->department)
            ->when($this->branch, fn ($q) => $q->where('branch_id', $this->branch->id))
            ->when($this->category, fn ($q) => $q->where('stock_category', $this->category))
            ->when($withOfficer && $this->officer !== null, fn ($q) => $q->where('officer_name', $this->officer));
    }
}
