<?php

namespace Tests\Feature\OnlineShop;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\FinancialYear;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Setting;
use App\Services\WooCommerce\OnlineShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Shared set-up: runs online-shop:setup, creates a "Drinks" sub-category under
 * Saleables, an active financial year, and fakes the WooCommerce REST API.
 */
abstract class OnlineShopTestCase extends TestCase
{
    use RefreshDatabase;

    protected const SHOP = 'https://shop.test/wp-json/wc/v3/';

    protected Branch $online;
    protected Branch $other;
    protected ProductCategory $saleables;
    protected ProductCategory $drinks;
    protected ProductCategory $office;

    /** WooCommerce state kept by the fake API */
    protected array $wooProducts = [];
    protected int $nextWooId = 1000;
    protected bool $wooDown = false;
    protected array $wooOrders = [];
    protected array $wooRefunds = [];

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.woocommerce', [
            'url' => 'https://shop.test', 'consumer_key' => 'ck_test', 'consumer_secret' => 'cs_test',
            'webhook_secret' => 'whsec_test', 'timeout' => 5,
        ]);

        $this->other = Branch::create(['name' => 'Main Store', 'code' => 'MAIN', 'is_active' => true]);
        $this->artisan('online-shop:setup')->assertSuccessful();
        Setting::set('online_shop_enabled', '1');

        $this->online    = Branch::where('code', 'ONLINE')->firstOrFail();
        $this->saleables = ProductCategory::findOrFail(OnlineShop::categoryId());
        $this->drinks    = ProductCategory::create(['name' => 'Drinks', 'parent_id' => $this->saleables->id, 'is_active' => true]);
        $this->office    = ProductCategory::create(['name' => 'Office use', 'is_active' => true]);

        FinancialYear::create([
            'name' => 'FY 2026', 'start_date' => now()->startOfYear(), 'end_date' => now()->endOfYear(),
            'is_active' => true, 'is_closed' => false,
        ]);

        $this->fakeWoo();
        OnlineShop::forgetSyncRequest();
    }

    protected function product(string $sku, ProductCategory $category, float $price, float $onlineQty, float $otherQty = 0): Product
    {
        $product = Product::create([
            'name' => "Product {$sku}", 'sku' => $sku, 'category_id' => $category->id,
            'unit' => 'piece', 'cost_price' => 1, 'selling_price' => $price, 'is_active' => true,
        ]);
        BranchStock::create(['branch_id' => $this->online->id, 'product_id' => $product->id, 'quantity' => $onlineQty]);
        BranchStock::create(['branch_id' => $this->other->id, 'product_id' => $product->id, 'quantity' => $otherQty]);
        OnlineShop::forgetSyncRequest();

        return $product;
    }

    /** All requests sent to a path, e.g. "products/batch". */
    protected function sent(string $path, string $method = 'POST'): array
    {
        return Http::recorded(fn (Request $r) => $r->method() === $method
            && str_starts_with($r->url(), self::SHOP . $path))
            ->map(fn ($pair) => $pair[0]->data())
            ->values()
            ->all();
    }

    private function fakeWoo(): void
    {
        Http::fake(function (Request $request) {
            if ($this->wooDown) {
                return Http::response(['message' => 'Server error'], 500);
            }

            $path = substr(strtok($request->url(), '?'), strlen(self::SHOP));
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            if ($path === 'products/categories' && $request->method() === 'POST') {
                return Http::response(['id' => $this->nextWooId++, 'name' => $request['name']], 201);
            }
            if (str_starts_with($path, 'products/categories/')) {
                return Http::response(['id' => (int) basename($path)]);
            }

            if ($path === 'products/batch') {
                $out = ['create' => [], 'update' => []];
                foreach ($request['create'] ?? [] as $item) {
                    $item['id'] = $this->nextWooId++;
                    $this->wooProducts[$item['id']] = $item;
                    $out['create'][] = $item;
                }
                foreach ($request['update'] ?? [] as $item) {
                    $this->wooProducts[$item['id']] = array_merge($this->wooProducts[$item['id']] ?? [], $item);
                    $out['update'][] = $this->wooProducts[$item['id']];
                }

                return Http::response($out);
            }

            if ($path === 'products' && $request->method() === 'GET') {
                $items = array_values($this->wooProducts);
                if (isset($query['sku'])) {
                    $items = array_values(array_filter($items, fn ($p) => ($p['sku'] ?? null) === $query['sku']));
                }

                return Http::response(($query['page'] ?? 1) > 1 ? [] : $items);
            }

            if ($path === 'orders') {
                return Http::response(($query['page'] ?? 1) > 1 ? [] : array_values($this->wooOrders));
            }
            if (preg_match('#^orders/(\d+)/refunds$#', $path, $m)) {
                return Http::response($this->wooRefunds[$m[1]] ?? []);
            }
            if (preg_match('#^orders/(\d+)$#', $path, $m)) {
                return Http::response($this->wooOrders[$m[1]] ?? [], isset($this->wooOrders[$m[1]]) ? 200 : 404);
            }

            return Http::response(['message' => "Unexpected {$request->method()} {$path}"], 404);
        });
    }

    /** A WooCommerce order as the REST API / webhook sends it (prices include 20% tax). */
    protected function wooOrder(int $id, string $status, array $lines, array $extra = []): array
    {
        $lineItems = [];
        foreach ($lines as $i => [$sku, $qty, $grossEach]) {
            $net = round($grossEach * $qty / 1.2, 2);
            $lineItems[] = [
                'id' => $i + 1, 'name' => "Item {$sku}", 'product_id' => 500 + $i, 'sku' => $sku,
                'quantity' => $qty, 'subtotal' => (string) $net, 'subtotal_tax' => (string) round($grossEach * $qty - $net, 2),
                'total' => (string) $net, 'total_tax' => (string) round($grossEach * $qty - $net, 2),
            ];
        }

        return array_merge([
            'id' => $id, 'number' => (string) $id, 'status' => $status,
            'date_paid' => $status === 'pending' ? null : now()->subMinute()->toIso8601String(),
            'date_paid_gmt' => $status === 'pending' ? null : now()->utc()->subMinute()->format('Y-m-d\TH:i:s'),
            'transaction_id' => "PSK-{$id}",
            'billing' => ['first_name' => 'Ama', 'last_name' => 'Mensah'],
            'line_items' => $lineItems,
            'shipping_total' => '20.00', 'shipping_tax' => '0.00',
            'fee_lines' => [['name' => 'Payment processing fee (1%)', 'total' => '1.41', 'total_tax' => '0']],
            'total_tax' => (string) round(array_sum(array_map(fn ($l) => (float) $l['total_tax'], $lineItems)), 2),
            'total' => '141.41',
            'refunds' => [],
        ], $extra);
    }
}
