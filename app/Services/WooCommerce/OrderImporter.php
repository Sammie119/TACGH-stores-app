<?php

namespace App\Services\WooCommerce;

use App\Models\BranchStock;
use App\Models\FinancialYear;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\ProductReturn;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Records WooCommerce orders in the Stores system (SRS FR-32).
 *
 *  - Paid order          → one sale of the Online Shop branch (payment method "paystack"),
 *                          sale items, stock reduced, "online_sale" stock movements.
 *  - Cancelled / refunded → pending returns, which staff approve in the Returns
 *                          screen; approval restores stock (existing flow).
 *
 * Safe to call repeatedly with the same order (webhook retries, polling):
 * the online_orders row is locked and a sale is only created once.
 * Problems are stored on online_orders.error instead of being thrown.
 */
class OrderImporter
{
    /** Order statuses in which money has not been received. */
    private const UNPAID = ['pending', 'failed', 'on-hold', 'checkout-draft', 'trash'];

    public function __construct(private WooClient $woo) {}

    public function import(array $order): ?OnlineOrder
    {
        $wooId = (int) ($order['id'] ?? 0);
        if (!$wooId) {
            return null;
        }

        $online = $this->findOrCreate($wooId);

        try {
            DB::transaction(function () use ($online, $order) {
                $online = OnlineOrder::whereKey($online->id)->lockForUpdate()->first();
                $online->fill($this->summary($order));

                if ($this->isPaid($order) && !$online->sale_id) {
                    $online->sale_id = $this->createSale($online, $order)->id;
                }

                if ($online->sale_id) {
                    $this->createReturns($online, $order);
                }

                $online->processed_at = now();
                if (!str_starts_with((string) $online->error, 'Stock shortfall')) {
                    $online->error = null;
                }
                $online->save();
            });
        } catch (\Throwable $e) {
            $online->refresh();
            $online->fill($this->summary($order));
            $online->error = $e->getMessage();
            $online->attempts++;
            $online->save();
            Log::warning("Online order {$wooId} not recorded: " . $e->getMessage());
        }

        return $online->fresh();
    }

    /** Re-import one order using fresh data from WooCommerce (Retry button). */
    public function retry(OnlineOrder $online): ?OnlineOrder
    {
        try {
            $order = $this->woo->order($online->woo_order_id);
        } catch (\Throwable $e) {
            $order = $online->payload ?? [];
        }

        return $this->import($order);
    }

    /**
     * Fetch orders modified since the last pull: a safety net for missed webhooks.
     * Returns the number of orders processed.
     */
    public function pullRecent(): int
    {
        $startedAt = now();
        $last = setting('online_shop_last_order_pull_at');
        $after = ($last ? Carbon::parse($last) : now()->subDay())->subMinutes(5)->utc()->format('Y-m-d\TH:i:s');

        $count = 0;
        for ($page = 1; $page <= 20; $page++) {
            $orders = $this->woo->ordersModifiedAfter($after, $page);
            foreach ($orders as $order) {
                $this->import($order);
                $count++;
            }
            if (count($orders) < 50) {
                break;
            }
        }

        OnlineShop::stamp('online_shop_last_order_pull_at', $startedAt);

        return $count;
    }

    // ── Steps ───────────────────────────────────────────────────────────

    private function findOrCreate(int $wooId): OnlineOrder
    {
        try {
            return OnlineOrder::firstOrCreate(['woo_order_id' => $wooId]);
        } catch (QueryException) {
            // Another request created it at the same moment
            return OnlineOrder::where('woo_order_id', $wooId)->firstOrFail();
        }
    }

    private function isPaid(array $order): bool
    {
        return !empty($order['date_paid'])
            && !in_array($order['status'] ?? '', self::UNPAID, true);
    }

    /** Fields copied from the order on every import. */
    private function summary(array $order): array
    {
        $goods = 0.0;
        foreach ($order['line_items'] ?? [] as $line) {
            $goods += (float) $line['total'] + (float) ($line['total_tax'] ?? 0);
        }
        $fees = 0.0;
        foreach ($order['fee_lines'] ?? [] as $fee) {
            $fees += (float) $fee['total'] + (float) ($fee['total_tax'] ?? 0);
        }
        $billing = $order['billing'] ?? [];
        $paidAt = $order['date_paid_gmt'] ?? null;

        return [
            'woo_order_number'   => (string) ($order['number'] ?? $order['id']),
            'status'             => $order['status'] ?? null,
            'paystack_reference' => ($order['transaction_id'] ?? '') ?: null,
            'customer_name'      => trim(($billing['first_name'] ?? '') . ' ' . ($billing['last_name'] ?? '')) ?: null,
            'goods_total'        => round($goods, 2),
            'delivery_total'     => round((float) ($order['shipping_total'] ?? 0) + (float) ($order['shipping_tax'] ?? 0), 2),
            'fee_total'          => round($fees, 2),
            'tax_total'          => (float) ($order['total_tax'] ?? 0),
            'order_total'        => (float) ($order['total'] ?? 0),
            'paid_at'            => $paidAt ? Carbon::parse($paidAt, 'UTC')->setTimezone(config('app.timezone')) : null,
            'payload'            => $order,
        ];
    }

    private function createSale(OnlineOrder $online, array $order): Sale
    {
        $financialYear = FinancialYear::getActive();
        if (!$financialYear) {
            throw new \RuntimeException('No active financial year: the sale cannot be recorded.');
        }

        $branchId = OnlineShop::branchId();
        $userId   = OnlineShop::userId();
        if (!$branchId || !$userId) {
            throw new \RuntimeException('Online shop is not set up: run php artisan online-shop:setup.');
        }

        // Resolve every line first, so an unknown SKU records nothing
        $lines = [];
        foreach ($order['line_items'] ?? [] as $line) {
            $sku = trim((string) ($line['sku'] ?? ''));
            $product = $sku !== '' ? Product::withTrashed()->where('sku', $sku)->first() : null;
            if (!$product) {
                throw new \RuntimeException("Unknown SKU \"{$sku}\" for \"" . ($line['name'] ?? 'item') . '": the sale cannot be recorded.');
            }

            $qty   = (float) $line['quantity'];
            // Prices include tax: WooCommerce stores line totals without tax, so add it back
            $gross = (float) $line['total'] + (float) ($line['total_tax'] ?? 0);
            $list  = (float) ($line['subtotal'] ?? $line['total']) + (float) ($line['subtotal_tax'] ?? $line['total_tax'] ?? 0);

            $lines[] = [
                'product'    => $product,
                'quantity'   => $qty,
                'unit_price' => $qty > 0 ? round($list / $qty, 2) : 0,
                'discount'   => round(max(0, $list - $gross), 2),
                'subtotal'   => round($gross, 2),
            ];
        }
        if (!$lines) {
            throw new \RuntimeException('Order has no items.');
        }

        $total  = round(array_sum(array_column($lines, 'subtotal')), 2);
        $number = $online->woo_order_number ?: $order['id'];

        $sale = Sale::create([
            'invoice_no'            => Sale::generateInvoiceNo(),
            'branch_id'             => $branchId,
            'user_id'               => $userId,
            'customer_id'           => null,
            'walkin_name'           => $online->customer_name,
            'financial_year_id'     => $financialYear->id,
            'total_amount'          => $total,
            'discount'              => 0, // discounts are already in the items
            'amount_paid'           => $total,
            'balance_due'           => 0,
            'payment_method'        => 'paystack',
            'transaction_reference' => $online->paystack_reference,
            'status'                => 'completed',
            'notes'                 => "Online order #{$number}",
        ]);

        // Date the sale when it was paid, if that falls inside the financial year
        if ($online->paid_at && $online->paid_at->lte(now()) && $online->paid_at->gte($financialYear->start_date)) {
            $sale->created_at = $online->paid_at;
            $sale->save();
        }

        $shortfalls = [];
        foreach ($lines as $line) {
            SaleItem::create([
                'sale_id'    => $sale->id,
                'product_id' => $line['product']->id,
                'quantity'   => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'discount'   => $line['discount'],
                'subtotal'   => $line['subtotal'],
            ]);

            $stock = BranchStock::firstOrCreate(
                ['branch_id' => $branchId, 'product_id' => $line['product']->id],
                ['quantity' => 0, 'last_updated' => now()]
            );

            // The customer has paid, so the sale is recorded even if stock is short
            if ((float) $stock->quantity < $line['quantity']) {
                $shortfalls[] = "{$line['product']->sku} (needed {$line['quantity']}, had {$stock->quantity})";
            }

            $stock->decrementStock($line['quantity']);

            StockMovement::record(
                branchId     : $branchId,
                productId    : $line['product']->id,
                userId       : $userId,
                type         : 'online_sale',
                quantity     : -$line['quantity'],
                balanceAfter : (float) $stock->quantity,
                referenceType: 'sale',
                referenceId  : $sale->id,
                notes        : "Online order #{$number} — {$sale->invoice_no}"
            );
        }

        if ($shortfalls) {
            $online->error = 'Stock shortfall in the Online Shop branch: ' . implode('; ', $shortfalls);
        }

        activity()
            ->performedOn($sale)
            ->causedBy(User::find($userId))
            ->log("Recorded online order #{$number}: {$sale->invoice_no}");

        return $sale;
    }

    /**
     * Create pending returns for refunds and cancellations not handled yet.
     * Each refund (by WooCommerce refund id) and a cancellation are handled once.
     */
    private function createReturns(OnlineOrder $online, array $order): void
    {
        $done   = $online->processed_returns ?? [];
        $number = $online->woo_order_number ?: $order['id'];

        if (!empty($order['refunds'])) {
            $pending = array_filter($order['refunds'], fn ($r) => !in_array('refund:' . $r['id'], $done, true));
            if ($pending) {
                $skuByProduct = collect($order['line_items'] ?? [])->pluck('sku', 'product_id');

                foreach ($this->woo->refunds((int) $order['id']) as $refund) {
                    $key = 'refund:' . $refund['id'];
                    if (in_array($key, $done, true)) {
                        continue;
                    }
                    foreach ($refund['line_items'] ?? [] as $line) {
                        $qty = abs((float) $line['quantity']);
                        if ($qty <= 0) {
                            continue; // amount-only refund: no goods come back
                        }
                        $sku = ($line['sku'] ?? '') ?: ($skuByProduct[$line['product_id'] ?? 0] ?? '');
                        $amount = abs((float) $line['total']) + abs((float) ($line['total_tax'] ?? 0));
                        $this->pendingReturn($online, $sku, $qty, $amount, "Online order #{$number}: refund #{$refund['id']}");
                    }
                    $done[] = $key;
                }
            }
        } elseif (($order['status'] ?? '') === 'cancelled' && !in_array('cancel', $done, true)) {
            foreach ($online->sale->items as $item) {
                $this->pendingReturn(
                    $online, $item->product?->sku ?? '', (float) $item->quantity, (float) $item->subtotal,
                    "Online order #{$number}: cancelled after payment"
                );
            }
            $done[] = 'cancel';
        }

        $online->processed_returns = $done;
    }

    private function pendingReturn(OnlineOrder $online, string $sku, float $qty, float $amount, string $reason): void
    {
        $product = Product::withTrashed()->where('sku', $sku)->first();
        if (!$product) {
            throw new \RuntimeException("Unknown SKU \"{$sku}\" in a refund: the return cannot be recorded.");
        }

        ProductReturn::create([
            'sale_id'       => $online->sale_id,
            'product_id'    => $product->id,
            'branch_id'     => OnlineShop::branchId(),
            'quantity'      => $qty,
            'refund_amount' => round($amount, 2),
            'reason'        => $reason,
            'type'          => 'refund',
            'status'        => 'pending',
            'processed_by'  => OnlineShop::userId(),
        ]);
    }
}
