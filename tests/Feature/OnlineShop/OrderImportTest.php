<?php

namespace Tests\Feature\OnlineShop;

use App\Http\Middleware\OnlineShopHeartbeat;
use App\Models\BranchStock;
use App\Models\OnlineOrder;
use App\Models\ProductReturn;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OrderImportTest extends OnlineShopTestCase
{
    private function webhook(array $order, ?string $secret = 'whsec_test')
    {
        $body = json_encode($order);
        $headers = ['CONTENT_TYPE' => 'application/json'];
        if ($secret) {
            $headers['HTTP_X_WC_WEBHOOK_SIGNATURE'] = base64_encode(hash_hmac('sha256', $body, $secret, true));
        }

        return $this->call('POST', '/api/online-shop/webhook', [], [], [], $headers, $body);
    }

    private function stock(int $productId): float
    {
        return (float) BranchStock::where('branch_id', $this->online->id)->where('product_id', $productId)->value('quantity');
    }

    public function test_rejects_bad_signature_and_accepts_ping(): void
    {
        $this->webhook(['id' => 1], 'wrong-secret')->assertStatus(401);
        $this->webhook(['id' => 1], null)->assertStatus(401);

        $this->webhook(['webhook_id' => 5])->assertOk(); // WooCommerce test ping
        $this->assertSame(0, OnlineOrder::count());
    }

    public function test_paid_order_becomes_one_online_shop_sale(): void
    {
        $a = $this->product('DRK-1', $this->drinks, 60, 10, 50);
        $b = $this->product('DRK-2', $this->drinks, 30, 5);

        $order = $this->wooOrder(101, 'processing', [['DRK-1', 1, 60], ['DRK-2', 2, 30]]);
        $this->webhook($order)->assertOk()->assertJson(['recorded' => true]);
        $this->webhook($order)->assertOk(); // WooCommerce sends it again

        $this->assertSame(1, Sale::count());
        $sale = Sale::with('items')->first();
        $this->assertSame($this->online->id, (int) $sale->branch_id);
        $this->assertSame('paystack', $sale->payment_method);
        $this->assertSame('PSK-101', $sale->transaction_reference);
        $this->assertSame('120.00', (string) $sale->total_amount); // goods incl. tax; no delivery or fee
        $this->assertSame('Ama Mensah', $sale->walkin_name);
        $this->assertCount(2, $sale->items);

        $this->assertSame(9.0, $this->stock($a->id));
        $this->assertSame(3.0, $this->stock($b->id));
        $this->assertSame(50.0, (float) BranchStock::where('branch_id', $this->other->id)->where('product_id', $a->id)->value('quantity'));
        $this->assertSame(2, StockMovement::where('type', 'online_sale')->count());

        $online = OnlineOrder::first();
        $this->assertSame($sale->id, (int) $online->sale_id);
        $this->assertSame('20.00', (string) $online->delivery_total);
        $this->assertSame('1.41', (string) $online->fee_total);
        $this->assertSame('20.00', (string) $online->tax_total);
        $this->assertNull($online->error);
    }

    public function test_unpaid_order_is_stored_but_not_sold(): void
    {
        $this->product('DRK-1', $this->drinks, 60, 10);

        $this->webhook($this->wooOrder(102, 'pending', [['DRK-1', 1, 60]]))->assertOk();

        $this->assertSame(0, Sale::count());
        $this->assertSame(1, OnlineOrder::count());
    }

    public function test_unknown_sku_records_nothing_and_keeps_the_error(): void
    {
        $this->product('DRK-1', $this->drinks, 60, 10);

        $this->webhook($this->wooOrder(103, 'processing', [['DRK-1', 1, 60], ['NOPE', 1, 10]]))
            ->assertOk()->assertJson(['recorded' => false]);

        $this->assertSame(0, Sale::count());
        $this->assertSame(10.0, $this->stock(\App\Models\Product::where('sku', 'DRK-1')->value('id')));
        $this->assertStringContainsString('Unknown SKU "NOPE"', OnlineOrder::first()->error);
    }

    public function test_short_stock_still_records_the_paid_sale_and_flags_it(): void
    {
        $this->product('DRK-1', $this->drinks, 60, 1);

        $this->webhook($this->wooOrder(104, 'processing', [['DRK-1', 3, 60]]))->assertOk();

        $this->assertSame(1, Sale::count());
        $this->assertStringStartsWith('Stock shortfall', OnlineOrder::first()->error);
    }

    public function test_cancelled_paid_order_creates_pending_returns_once(): void
    {
        $this->product('DRK-1', $this->drinks, 60, 10);
        $this->webhook($this->wooOrder(105, 'processing', [['DRK-1', 2, 60]]));

        $cancelled = $this->wooOrder(105, 'cancelled', [['DRK-1', 2, 60]]);
        $this->webhook($cancelled)->assertOk();
        $this->webhook($cancelled)->assertOk();

        $this->assertSame(1, ProductReturn::count());
        $return = ProductReturn::first();
        $this->assertSame('pending', $return->status);
        $this->assertSame('2.00', (string) $return->quantity);
        $this->assertSame($this->online->id, (int) $return->branch_id);
        $this->assertSame(8.0, $this->stock($return->product_id)); // restored only when staff approve
    }

    public function test_partial_refund_creates_a_return_for_refunded_items(): void
    {
        $this->product('DRK-1', $this->drinks, 60, 10);
        $this->product('DRK-2', $this->drinks, 30, 10);
        $this->webhook($this->wooOrder(106, 'processing', [['DRK-1', 1, 60], ['DRK-2', 2, 30]]));

        $this->wooRefunds[106] = [[
            'id' => 9001,
            'line_items' => [['product_id' => 501, 'sku' => '', 'quantity' => -1, 'total' => '-25.00', 'total_tax' => '-5.00']],
        ]];
        $this->webhook($this->wooOrder(106, 'processing', [['DRK-1', 1, 60], ['DRK-2', 2, 30]], [
            'refunds' => [['id' => 9001, 'total' => '-30.00']],
        ]))->assertOk();

        $return = ProductReturn::sole();
        $this->assertSame('DRK-2', $return->product->sku);   // matched through the order line
        $this->assertSame('1.00', (string) $return->quantity);
        $this->assertSame('30.00', (string) $return->refund_amount);
        $this->assertSame(['refund:9001'], OnlineOrder::first()->processed_returns);
    }

    public function test_pull_imports_orders_missed_by_webhooks(): void
    {
        $this->product('DRK-1', $this->drinks, 60, 10);
        $this->wooOrders[107] = $this->wooOrder(107, 'completed', [['DRK-1', 1, 60]]);

        $this->artisan('online-shop:pull-orders')->assertSuccessful();

        $this->assertSame(1, Sale::count());
        $this->assertNotNull(setting('online_shop_last_order_pull_at'));
    }

    public function test_heartbeat_pulls_orders_at_most_once_per_ten_minutes(): void
    {
        $this->actingAs(User::create([
            'name' => 'Staff', 'email' => 'staff@example.com', 'password' => bcrypt('x'), 'is_active' => true,
        ]));
        $heartbeat = new OnlineShopHeartbeat();
        $request = Request::create('/dashboard');
        $request->setUserResolver(fn () => auth()->user());

        $heartbeat->terminate($request, new Response());
        $heartbeat->terminate($request, new Response());

        $this->assertCount(1, $this->sent('orders', 'GET'));
        $this->assertNotNull(setting('online_shop_last_full_sync_at')); // daily full sync ran too
    }

    public function test_retry_records_an_order_after_the_problem_is_fixed(): void
    {
        $this->webhook($this->wooOrder(108, 'processing', [['DRK-9', 1, 60]]));
        $online = OnlineOrder::first();
        $this->assertNotNull($online->error);

        $this->product('DRK-9', $this->drinks, 60, 10);
        $this->wooOrders[108] = $this->wooOrder(108, 'processing', [['DRK-9', 1, 60]]);

        $result = app(\App\Services\WooCommerce\OrderImporter::class)->retry($online);

        $this->assertNotNull($result->sale_id);
        $this->assertNull($result->error);
    }
}
