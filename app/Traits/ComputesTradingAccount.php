<?php

namespace App\Traits;

use App\Models\BankDeposit;
use App\Models\BranchStock;
use App\Models\Consignment;
use App\Models\ConsignmentPayment;
use App\Models\FinancialYear;
use App\Models\ProductReturn;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

trait ComputesTradingAccount
{
    // Values today's stock at today's cost_price (always correct — "today" is
    // today), then walks the value back to $asOfDate by undoing the *value*
    // of StockMovement rows that happened after it, each at its own recorded
    // unit_cost (the snapshot StockMovement::record() takes at write time).
    // Movements recorded before that snapshot existed have a null unit_cost
    // and fall back to current cost_price via COALESCE — identical to the
    // old behavior for historical data, improved for anything recorded since.
    protected function inventoryValueAsOf(?int $branchId, string $asOfDate): float
    {
        $currentValue = BranchStock::join('products', 'branch_stock.product_id', '=', 'products.id')
            ->whereNull('products.deleted_at')
            ->where('products.is_active', true)
            ->when($branchId, fn($q) => $q->where('branch_stock.branch_id', $branchId))
            ->selectRaw('SUM(branch_stock.quantity * products.cost_price) as value')
            ->value('value') ?? 0;

        $reversalValue = StockMovement::join('products', 'stock_movements.product_id', '=', 'products.id')
            ->whereDate('stock_movements.created_at', '>', $asOfDate)
            ->whereNull('products.deleted_at')
            ->where('products.is_active', true)
            ->when($branchId, fn($q) => $q->where('stock_movements.branch_id', $branchId))
            ->selectRaw('SUM(stock_movements.quantity * COALESCE(stock_movements.unit_cost, products.cost_price)) as value')
            ->value('value') ?? 0;

        return (float) ($currentValue - $reversalValue);
    }

    // Sales for the period = net sales (completed sales, less approved
    // returns). Purchases = received/partial purchase orders placed in the
    // period (same convention as ReportController::profitLoss()'s
    // "Purchases (expenses)"). Opening/closing inventory are reconstructed
    // via inventoryValueAsOf(); COGS is derived as the plug
    // (Opening + Purchases − Closing) rather than computed independently —
    // this is the standard trading-account shape and sidesteps the missing
    // historical-cost problem for COGS itself.
    protected function computeTradingAccountFigures(?int $branchId, string $dateFrom, string $dateTo): array
    {
        $sales = Sale::where('status', 'completed')
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->sum('total_amount');

        $refunds = ProductReturn::where('status', 'approved')
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->sum('refund_amount');

        $sales -= $refunds;

        $purchases = PurchaseOrder::whereIn('status', ['received', 'partial'])
            ->whereDate('order_date', '>=', $dateFrom)
            ->whereDate('order_date', '<=', $dateTo)
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->sum('total_amount');

        $opening = $this->inventoryValueAsOf($branchId, Carbon::parse($dateFrom)->subDay()->format('Y-m-d'));
        $closing = $this->inventoryValueAsOf($branchId, $dateTo);

        $cogas       = $opening + $purchases;
        $cogs        = $cogas - $closing;
        $grossProfit = $sales - $cogs;

        return compact('sales', 'opening', 'purchases', 'cogas', 'closing', 'cogs', 'grossProfit');
    }

    // Builds the Dr/Cr line items shared by the Trial Balance web view,
    // Excel export, and PDF. Balance-sheet lines (cash/bank/receivables/
    // payables/inventory) are "as of" $asOf; Sales/COGS are accumulated
    // from the active financial year's start through $asOf, via the same
    // figures the Trading Account report uses. Owner's Equity is a
    // computed balancing plug, not a tracked capital account — there is
    // no real ledger behind this report.
    protected function trialBalanceLines(?int $branchId, string $asOf): array
    {
        $fyStart = FinancialYear::getActive()?->start_date?->format('Y-m-d')
            ?? now()->startOfYear()->format('Y-m-d');

        $figures = $this->computeTradingAccountFigures($branchId, $fyStart, $asOf);

        $cashiers = User::where('is_active', true)
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->pluck('id');

        $cashInHand = Sale::whereIn('user_id', $cashiers)
                ->where('payment_method', 'cash')->where('status', 'completed')
                ->whereDate('created_at', '<=', $asOf)
                ->sum(DB::raw('total_amount - balance_due'))
            + Sale::whereIn('user_id', $cashiers)
                ->where('payment_method', 'split')->where('split_method_1', 'cash')
                ->where('status', 'completed')->whereDate('created_at', '<=', $asOf)
                ->sum('split_amount_1')
            + Sale::whereIn('user_id', $cashiers)
                ->where('payment_method', 'split')->where('split_method_2', 'cash')
                ->where('status', 'completed')->whereDate('created_at', '<=', $asOf)
                ->sum('split_amount_2')
            + ConsignmentPayment::whereIn('paid_by', $cashiers)
                ->where('payment_method', 'cash')
                ->whereDate('payment_date', '<=', $asOf)
                ->sum('amount')
            - BankDeposit::whereIn('deposited_by', $cashiers)
                ->where('status', 'verified')
                ->whereDate('deposit_date', '<=', $asOf)
                ->sum('amount');

        $bank = BankDeposit::where('status', 'verified')
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->whereDate('deposit_date', '<=', $asOf)
            ->sum('amount');

        $receivableSales = Sale::where('status', 'partial')
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->whereDate('created_at', '<=', $asOf)
            ->sum('balance_due');

        $receivableConsignments = Consignment::whereIn('status', ['dispatched', 'partial'])
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->whereDate('created_at', '<=', $asOf)
            ->sum('balance_due');

        $inventory = $this->inventoryValueAsOf($branchId, $asOf);

        $payables = PurchaseOrder::whereNotIn('status', ['draft', 'cancelled'])
            ->when($branchId, fn($q) => $q->where('branch_id', $branchId))
            ->whereDate('created_at', '<=', $asOf)
            ->sum('balance_due');

        $debits = [
            ['label' => 'Cash in Hand', 'amount' => $cashInHand],
            ['label' => 'Bank', 'amount' => $bank],
            ['label' => 'Accounts Receivable — Sales', 'amount' => $receivableSales],
            ['label' => 'Accounts Receivable — Consignments', 'amount' => $receivableConsignments],
            ['label' => 'Inventory', 'amount' => $inventory],
            ['label' => 'Cost of Goods Sold', 'amount' => $figures['cogs']],
        ];

        $credits = [
            ['label' => 'Accounts Payable', 'amount' => $payables],
            ['label' => 'Sales Revenue', 'amount' => $figures['sales']],
        ];

        $totalDebits  = collect($debits)->sum('amount');
        $totalCredits = collect($credits)->sum('amount');

        $credits[] = [
            'label'  => "Owner's Equity / Retained Earnings (balancing figure)",
            'amount' => $totalDebits - $totalCredits,
        ];

        return [
            'debits'       => $debits,
            'credits'      => $credits,
            'totalDebits'  => $totalDebits,
            'totalCredits' => $totalDebits, // balances by construction
            'fyStart'      => $fyStart,
        ];
    }
}
