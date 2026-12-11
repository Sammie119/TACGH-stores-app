<?php

namespace Tests\Feature\OnlineShop;

use App\Models\BranchStock;
use App\Services\WooCommerce\OnlineShop;
use App\Services\WooCommerce\ProductSync;

class ProductSyncTest extends OnlineShopTestCase
{
    private function sync(bool $full = false): array
    {
        return app(ProductSync::class)->syncChanged($full);
    }

    public function test_lists_saleables_products_as_drafts_with_whole_unit_stock(): void
    {
        $this->product('DRK-1', $this->drinks, 10.5, 12.75, 40);
        $this->product('OFF-1', $this->office, 99, 5);

        $stats = $this->sync();

        $this->assertSame(1, $stats['created']);
        $created = $this->sent('products/batch')[0]['create'];
        $this->assertCount(1, $created);
        $this->assertSame('DRK-1', $created[0]['sku']);
        $this->assertSame('draft', $created[0]['status']);
        $this->assertSame('10.50', $created[0]['regular_price']);
        $this->assertSame(12, $created[0]['stock_quantity']);      // Online Shop branch only, rounded down
        $this->assertSame('no', $created[0]['backorders']);
        $this->assertSame([['id' => $this->drinks->fresh()->woo_category_id]], $created[0]['categories']);
        $this->assertCount(1, $this->sent('products/categories'));  // "Drinks" created once
    }

    public function test_second_run_without_changes_sends_nothing(): void
    {
        $this->product('DRK-1', $this->drinks, 10, 3);
        $this->sync();

        $this->sync();

        $this->assertCount(1, $this->sent('products/batch'));
    }

    public function test_online_branch_stock_change_requests_one_sync_and_updates_stock(): void
    {
        $product = $this->product('DRK-1', $this->drinks, 10, 3);
        $this->sync();

        // Stock changed in another branch: nothing to do
        BranchStock::where('branch_id', $this->other->id)->where('product_id', $product->id)->update(['quantity' => 1]);
        BranchStock::where('branch_id', $this->other->id)->first()->incrementStock(5);
        $this->assertFalse(OnlineShop::syncRequested());

        // Same path as the product import (updateOrCreate on the Online Shop branch)
        BranchStock::updateOrCreate(
            ['branch_id' => $this->online->id, 'product_id' => $product->id],
            ['quantity' => 9]
        );
        $this->assertTrue(OnlineShop::syncRequested());

        OnlineShop::runPendingSync();

        $batches = $this->sent('products/batch');
        $this->assertCount(2, $batches);
        $this->assertSame(9, $batches[1]['update'][0]['stock_quantity']);
        $this->assertSame($product->fresh()->woo_product_id, $batches[1]['update'][0]['id']);
    }

    public function test_price_change_is_sent_without_changing_publish_status(): void
    {
        $product = $this->product('DRK-1', $this->drinks, 10, 3);
        $this->sync();

        $product->update(['selling_price' => 12]);
        $this->assertTrue(OnlineShop::syncRequested());
        OnlineShop::runPendingSync();

        $update = $this->sent('products/batch')[1]['update'][0];
        $this->assertSame('12.00', $update['regular_price']);
        $this->assertArrayNotHasKey('status', $update); // staff decide when to publish
    }

    public function test_moving_a_product_out_of_saleables_unpublishes_it(): void
    {
        $product = $this->product('DRK-1', $this->drinks, 10, 3);
        $this->sync();

        $product->update(['category_id' => $this->office->id]);
        OnlineShop::runPendingSync();

        $this->assertSame(['id' => $product->fresh()->woo_product_id, 'status' => 'draft'],
            $this->sent('products/batch')[1]['update'][0]);

        // And it is not sent again
        $this->sync();
        $this->assertCount(2, $this->sent('products/batch'));
    }

    public function test_deactivated_product_is_unpublished(): void
    {
        $product = $this->product('DRK-1', $this->drinks, 10, 3);
        $this->sync();

        $product->update(['is_active' => false]);
        OnlineShop::runPendingSync();

        $this->assertSame('draft', $this->sent('products/batch')[1]['update'][0]['status']);
    }

    public function test_failed_push_is_retried_on_the_next_run(): void
    {
        $product = $this->product('DRK-1', $this->drinks, 10, 3);

        $this->wooDown = true;
        $this->assertSame(1, $this->sync()['failed']);
        $this->assertNull($product->fresh()->woo_synced_hash);

        $this->wooDown = false;
        $this->assertSame(1, $this->sync()['created']);
        $this->assertNotNull($product->fresh()->woo_product_id);
    }

    public function test_existing_shop_product_with_same_sku_is_linked_not_duplicated(): void
    {
        $this->wooProducts[777] = ['id' => 777, 'sku' => 'DRK-1', 'parent_id' => 0, 'status' => 'publish'];
        $product = $this->product('DRK-1', $this->drinks, 10, 3);

        $stats = $this->sync();

        $this->assertSame(1, $stats['linked']);
        $this->assertSame(0, $stats['created']);
        $this->assertSame(777, (int) $product->fresh()->woo_product_id);
        $this->assertSame(777, $this->sent('products/batch')[0]['update'][0]['id']);
    }

    public function test_full_sync_resends_everything(): void
    {
        $this->product('DRK-1', $this->drinks, 10, 3);
        $this->product('DRK-2', $this->drinks, 11, 4);
        $this->sync();

        $stats = $this->sync(full: true);

        $this->assertSame(2, $stats['updated']);
        $this->assertNotNull(setting('online_shop_last_full_sync_at'));
    }

    public function test_nothing_is_requested_when_sync_is_turned_off(): void
    {
        \App\Models\Setting::set('online_shop_enabled', '0');
        $product = $this->product('DRK-1', $this->drinks, 10, 3);

        $product->update(['selling_price' => 15]);

        $this->assertFalse(OnlineShop::syncRequested());
    }

    public function test_setup_can_run_twice(): void
    {
        $this->artisan('online-shop:setup')->assertSuccessful();

        $this->assertSame(1, \App\Models\Branch::where('code', 'ONLINE')->count());
        $this->assertSame(1, \App\Models\ProductCategory::where('name', 'Saleables')->count());
        $this->assertSame(1, \App\Models\User::where('email', 'online-shop@system.local')->count());
        $this->assertSame('1', setting('online_shop_enabled')); // the on/off choice is kept
    }
}
