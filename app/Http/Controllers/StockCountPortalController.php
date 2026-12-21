<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockPeriod;
use App\Support\QuantityExpression;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Public stock count portal, linked from the login page while a stock period is active.
 *
 * Entries can be edited only from the device that saved them: on save the browser
 * receives an edit key (only its sha256 is stored) and must send it back in the
 * X-Edit-Key header to open or update the entry.
 */
class StockCountPortalController extends Controller
{
    public function show()
    {
        $stockPeriod = StockPeriod::getActive();

        if (!$stockPeriod) {
            return response()->view('stock-count.unavailable', [], 503);
        }

        return view('stock-count.index', [
            'stockPeriod' => $stockPeriod,
            'branches'    => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'departments' => StockCount::DEPARTMENTS,
            'categories'  => StockCount::CATEGORIES,
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        if (!StockPeriod::getActive()) {
            return $this->unavailable();
        }

        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $like = '%' . addcslashes($q, '%_\\') . '%';

        $products = Product::where('is_active', true)
            ->where(fn ($w) => $w->where('name', 'like', $like)
                ->orWhere('sku', 'like', $like)
                ->orWhere('barcode', 'like', $like))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'sku', 'unit']);

        return response()->json($products->map->only(['id', 'name', 'sku', 'unit'])->values());
    }

    /** Entry history for the active period: names, dates and locations only. */
    public function entries(): JsonResponse
    {
        $active = StockPeriod::getActive();
        if (!$active) {
            return $this->unavailable();
        }

        $entries = StockCount::with('branch:id,name')
            ->where('stock_period_id', $active->id)
            ->latest('id')
            ->limit(200)
            ->get(['id', 'reference', 'officer_name', 'branch_id', 'created_at', 'edited_at']);

        return response()->json($entries->map(fn (StockCount $c) => [
            'id'           => $c->id,
            'reference'    => $c->reference,
            'officer_name' => $c->officer_name,
            'branch'       => $c->branch?->name,
            'created_at'   => $c->created_at?->toIso8601String(),
            'edited_at'    => $c->edited_at?->toIso8601String(),
        ])->values());
    }

    /** Full entry, for editing on the device that saved it. */
    public function entry(Request $request, StockCount $stockCount): JsonResponse
    {
        if ($denied = $this->denyEdit($request, $stockCount)) {
            return $denied;
        }

        $stockCount->load(['items' => fn ($q) => $q->orderBy('id'),
                           'items.product' => fn ($q) => $q->withTrashed()]);

        return response()->json([
            'id'               => $stockCount->id,
            'reference'        => $stockCount->reference,
            'officer_name'     => $stockCount->officer_name,
            'department'       => $stockCount->department,
            'department_other' => $stockCount->department_other ?? '',
            'branch_id'        => $stockCount->branch_id,
            'stock_category'   => $stockCount->stock_category,
            'items'            => $stockCount->items->map(fn ($item) => [
                'product'  => $item->product?->only(['id', 'name', 'sku', 'unit']),
                'quantity' => $item->quantity_input,
            ])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        // A repeated submission (double click, retry after a dropped connection) returns the original record.
        $token = (string) $request->input('submission_token');
        if ($token !== '' && ($existing = StockCount::withCount('items')->where('submission_token', $token)->first())) {
            return $this->saved($existing);
        }

        $result = $this->validateSubmission($request, true);
        if ($result instanceof JsonResponse) {
            return $result;
        }
        [$data, $rows] = $result;

        $editKey = Str::random(40);

        try {
            $count = DB::transaction(function () use ($data, $rows, $request, $editKey) {
                $count = StockCount::create($this->headerAttributes($data) + [
                    'stock_period_id'  => $data['stock_period_id'],
                    'submission_token' => $data['submission_token'],
                    'edit_key_hash'    => hash('sha256', $editKey),
                    'ip_address'       => $request->ip(),
                    'user_agent'       => mb_substr((string) $request->userAgent(), 0, 512),
                ]);

                $count->update(['reference' => 'SC-' . now()->format('Y') . '-' . str_pad($count->id, 6, '0', STR_PAD_LEFT)]);
                $count->items()->createMany($rows);

                return $count;
            });
        } catch (QueryException $e) {
            // Two identical submissions raced past the check above: return the one that won.
            if ($existing = StockCount::withCount('items')->where('submission_token', $data['submission_token'])->first()) {
                return $this->saved($existing);
            }
            Log::error('Stock count save failed', ['error' => $e->getMessage()]);
            return $this->failed('The stock count could not be saved because of a system error. Your entries are still on the page. Please try again.', [], 500);
        }

        return $this->saved($count->loadCount('items'), $editKey);
    }

    public function update(Request $request, StockCount $stockCount): JsonResponse
    {
        if ($denied = $this->denyEdit($request, $stockCount)) {
            return $denied;
        }

        $result = $this->validateSubmission($request, false, $stockCount);
        if ($result instanceof JsonResponse) {
            return $result;
        }
        [$data, $rows] = $result;

        try {
            DB::transaction(function () use ($stockCount, $data, $rows, $request) {
                $stockCount->load('items');

                // Keep the previous version for the audit trail.
                $stockCount->revisions()->create([
                    'snapshot' => [
                        'officer_name'     => $stockCount->officer_name,
                        'department'       => $stockCount->department,
                        'department_other' => $stockCount->department_other,
                        'branch_id'        => $stockCount->branch_id,
                        'stock_category'   => $stockCount->stock_category,
                        'items'            => $stockCount->items->map->only(['product_id', 'quantity_input', 'total_quantity'])->values(),
                        'saved_at'         => ($stockCount->edited_at ?? $stockCount->created_at)?->toIso8601String(),
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
                ]);

                $stockCount->update($this->headerAttributes($data) + ['edited_at' => now()]);
                $stockCount->items()->delete();
                $stockCount->items()->createMany($rows);
            });
        } catch (QueryException $e) {
            Log::error('Stock count update failed', ['id' => $stockCount->id, 'error' => $e->getMessage()]);
            return $this->failed('The changes could not be saved because of a system error. Your entries are still on the page. Please try again.', [], 500);
        }

        return $this->saved($stockCount->loadCount('items'));
    }

    /**
     * Shared rules for new and edited counts. Returns [validated data, item rows] or an error response.
     */
    private function validateSubmission(Request $request, bool $isNew, ?StockCount $existing = null): array|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'submission_token' => $isNew ? 'required|uuid' : 'nullable',
            'stock_period_id'  => $isNew ? 'required|integer' : 'nullable',
            'officer_name'     => 'required|string|max:255',
            'department'       => ['required', Rule::in(array_keys(StockCount::DEPARTMENTS))],
            'department_other' => 'nullable|required_if:department,other|string|max:255',
            'branch_id'        => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'stock_category'   => ['required', Rule::in(array_keys(StockCount::CATEGORIES))],
            'items'            => 'required|array|min:1|max:500',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity'   => 'required|string|max:255',
        ], [
            'officer_name.required'        => 'Enter the officer name.',
            'department_other.required_if' => 'Enter the department name.',
            'branch_id.required'           => 'Select a location.',
            'branch_id.exists'             => 'The selected location is not available.',
            'stock_category.required'      => 'Select a stock category.',
            'items.required'               => 'Add at least one product.',
            'items.min'                    => 'Add at least one product.',
            'items.*.product_id.required'  => 'Select a product.',
            'items.*.quantity.required'    => 'Enter a quantity.',
        ]);

        if ($validator->fails()) {
            return $this->failed('Please correct the highlighted fields.', $validator->errors()->toArray());
        }

        $data   = $validator->validated();
        $active = StockPeriod::getActive();

        if ($isNew && (!$active || (int) $data['stock_period_id'] !== $active->id)) {
            return $this->failed('The stock period has changed or closed. Your entries were not saved. Reload the page to count against the current period.', [
                'stock_period_id' => ['The stock period is no longer active.'],
            ]);
        }

        // When editing, products already on the saved count stay acceptable even if deactivated since.
        $productIds = collect($data['items'])->pluck('product_id')->map(fn ($id) => (int) $id);
        $validIds   = Product::where('is_active', true)->whereIn('id', $productIds)->pluck('id')
            ->merge($existing ? $existing->items()->pluck('product_id') : [])
            ->flip();

        $errors = [];
        $seen   = [];
        $rows   = [];
        foreach ($data['items'] as $i => $item) {
            $pid = (int) $item['product_id'];

            if (!isset($validIds[$pid])) {
                $errors["items.$i.product_id"][] = 'This product is not available.';
            } elseif (isset($seen[$pid])) {
                $errors["items.$i.product_id"][] = 'This product is already on row ' . ($seen[$pid] + 1) . '. Combine the quantities there, e.g. =20+15.';
            } else {
                $seen[$pid] = $i;
            }

            try {
                $total = QuantityExpression::evaluate($item['quantity']);
                if ($total < 0) {
                    $errors["items.$i.quantity"][] = 'Quantity cannot be negative.';
                }
            } catch (InvalidArgumentException $e) {
                $errors["items.$i.quantity"][] = $e->getMessage();
                $total = null;
            }

            $rows[] = [
                'product_id'     => $pid,
                'quantity_input' => trim($item['quantity']),
                'total_quantity' => $total,
            ];
        }

        if ($errors) {
            return $this->failed('Some rows could not be saved. Please correct the highlighted rows.', $errors);
        }

        return [$data, $rows];
    }

    private function headerAttributes(array $data): array
    {
        return [
            'branch_id'        => $data['branch_id'],
            'officer_name'     => trim($data['officer_name']),
            'department'       => $data['department'],
            'department_other' => $data['department'] === 'other' ? trim($data['department_other']) : null,
            'stock_category'   => $data['stock_category'],
        ];
    }

    /** Only the device holding the edit key may open or change an entry, and only while its period is active. */
    private function denyEdit(Request $request, StockCount $stockCount): ?JsonResponse
    {
        if (!$stockCount->editKeyMatches($request->header('X-Edit-Key'))) {
            return response()->json(['message' => 'This entry can only be changed on the device that saved it.'], 403);
        }

        $active = StockPeriod::getActive();
        if (!$active || $active->id !== $stockCount->stock_period_id) {
            return response()->json(['message' => 'This stock period is closed; entries can no longer be changed.'], 403);
        }

        return null;
    }

    private function saved(StockCount $count, ?string $editKey = null): JsonResponse
    {
        return response()->json(array_filter([
            'id'         => $count->id,
            'reference'  => $count->reference,
            'item_count' => $count->items_count,
            'edit_key'   => $editKey,
        ], fn ($v) => $v !== null));
    }

    private function unavailable(): JsonResponse
    {
        return response()->json(['message' => 'Stock counting is currently unavailable.'], 403);
    }

    private function failed(string $message, array $errors, int $status = 422): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => $errors], $status);
    }
}
