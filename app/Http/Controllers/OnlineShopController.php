<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\WooCommerce\OnlineShop;
use App\Services\WooCommerce\OrderImporter;
use App\Services\WooCommerce\ProductSync;
use Illuminate\Http\Request;

/**
 * Status page for the online shop integration, with manual sync buttons.
 * Super admins only, like Settings.
 */
class OnlineShopController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (!auth()->user()->hasRole('super_admin')) {
                abort(403, 'Only super admins can manage the online shop integration.');
            }

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $root = ProductCategory::find(OnlineShop::categoryId());
        $categoryIds = $root ? $root->getAllDescendantIds() : [];

        $listable = Product::whereIn('category_id', $categoryIds)->where('is_active', true);

        $orders = OnlineOrder::with('sale')
            ->when($request->boolean('problems'), fn ($q) => $q->withErrors())
            ->latest('updated_at')
            ->paginate(25)
            ->withQueryString();

        return view('online-shop.index', [
            'enabled'      => OnlineShop::enabled(),
            'configured'   => OnlineShop::configured(),
            'shopUrl'      => config('services.woocommerce.url'),
            'branch'       => Branch::find(OnlineShop::branchId()),
            'category'     => $root,
            'listedCount'  => (clone $listable)->count(),
            'linkedCount'  => (clone $listable)->whereNotNull('woo_product_id')->count(),
            'waitingCount' => (clone $listable)->whereNull('woo_synced_hash')->count(),
            'problemCount' => OnlineOrder::withErrors()->count(),
            'lastSync'     => setting('online_shop_last_sync_at'),
            'lastFullSync' => setting('online_shop_last_full_sync_at'),
            'lastPull'     => setting('online_shop_last_order_pull_at'),
            'orders'       => $orders,
        ]);
    }

    public function sync(ProductSync $sync)
    {
        if (!OnlineShop::configured()) {
            return back()->with('error', 'The online shop is not configured yet.');
        }

        $s = $sync->syncChanged(full: true);

        return back()->with(
            $s['failed'] ? 'error' : 'success',
            "Sync finished: {$s['created']} created, {$s['updated']} updated, {$s['unlisted']} unlisted, "
            . "{$s['linked']} linked, {$s['failed']} failed." . ($s['failed'] ? ' See the application log for details.' : '')
        );
    }

    public function pull(OrderImporter $importer)
    {
        if (!OnlineShop::configured()) {
            return back()->with('error', 'The online shop is not configured yet.');
        }

        try {
            $count = $importer->pullRecent();
        } catch (\Throwable $e) {
            return back()->with('error', 'Could not reach the online shop: ' . $e->getMessage());
        }

        return back()->with('success', "Checked the online shop: {$count} order(s) processed.");
    }

    public function retry(OnlineOrder $onlineOrder, OrderImporter $importer)
    {
        $result = $importer->retry($onlineOrder);

        return back()->with(
            $result?->error && !$result->sale_id ? 'error' : 'success',
            $result?->error && !$result->sale_id
                ? "Order #{$onlineOrder->woo_order_number} still failed: {$result->error}"
                : "Order #{$onlineOrder->woo_order_number} processed."
        );
    }
}
