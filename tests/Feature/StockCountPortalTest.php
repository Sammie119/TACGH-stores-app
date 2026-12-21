<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StockCount;
use App\Models\StockPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockCountPortalTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private StockPeriod $period;
    private Product $pen;
    private Product $soap;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create(['name' => 'Main Store', 'code' => 'MAIN', 'is_active' => true]);
        $this->period = StockPeriod::create([
            'name' => 'Year-end 2026', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'is_active' => true,
        ]);
        $cat = ProductCategory::create(['name' => 'General', 'is_active' => true]);
        $make = fn ($name, $sku, $active = true) => Product::create([
            'name' => $name, 'sku' => $sku, 'category_id' => $cat->id, 'unit' => 'piece',
            'cost_price' => 1, 'selling_price' => 2, 'is_active' => $active,
        ]);
        $this->pen  = $make('Blue Pen', 'PEN-1');
        $this->soap = $make('Bath Soap', 'SOAP-1');
        $make('Blue Folder (old)', 'FOLD-1', false);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'submission_token' => (string) Str::uuid(),
            'stock_period_id'  => $this->period->id,
            'officer_name'     => 'Kofi Mensah',
            'department'       => 'stores',
            'department_other' => '',
            'branch_id'        => $this->branch->id,
            'stock_category'   => 'saleable_stock',
            'items'            => [
                ['product_id' => $this->pen->id,  'quantity' => '=20+15-5'],
                ['product_id' => $this->soap->id, 'quantity' => '12'],
            ],
        ], $overrides);
    }

    public function test_portal_shows_the_active_period_and_branches(): void
    {
        $this->get('/stock-count')->assertOk()
            ->assertSee('Year-end 2026')
            ->assertSee('Main Store')
            ->assertSee('images/tac-logo.png');
    }

    public function test_portal_explains_when_no_period_is_active(): void
    {
        $this->period->update(['is_active' => false]);

        $this->get('/stock-count')->assertStatus(503)->assertSee('Stock counting is currently unavailable');
        $this->getJson('/stock-count/products?q=pen')->assertForbidden();
        $this->postJson('/stock-count', $this->payload())->assertStatus(422);
        $this->assertSame(0, StockCount::count());
    }

    public function test_product_search_returns_only_active_matches(): void
    {
        $this->getJson('/stock-count/products?q=blue')->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Blue Pen');
        $this->getJson('/stock-count/products?q=SOAP-')->assertOk()->assertJsonPath('0.name', 'Bath Soap');
        $this->getJson('/stock-count/products?q=b')->assertOk()->assertJsonCount(0);
    }

    public function test_saves_a_count_with_server_calculated_totals(): void
    {
        $response = $this->postJson('/stock-count', $this->payload())->assertOk()
            ->assertJsonPath('item_count', 2);

        $count = StockCount::with('items')->sole();
        $this->assertSame($count->reference, $response->json('reference'));
        $this->assertMatchesRegularExpression('/^SC-\d{4}-\d{6}$/', $count->reference);
        $this->assertSame('Kofi Mensah', $count->officer_name);
        $this->assertSame($this->period->id, $count->stock_period_id);
        $this->assertSame('saleable_stock', $count->stock_category);

        $pen = $count->items->firstWhere('product_id', $this->pen->id);
        $this->assertSame('=20+15-5', $pen->quantity_input);
        $this->assertEquals(30, $pen->total_quantity);
        $this->assertEquals(12, $count->items->firstWhere('product_id', $this->soap->id)->total_quantity);
    }

    public function test_same_submission_token_is_saved_only_once(): void
    {
        $payload = $this->payload();

        $first  = $this->postJson('/stock-count', $payload)->assertOk()->json('reference');
        $second = $this->postJson('/stock-count', $payload)->assertOk()->json('reference');

        $this->assertSame($first, $second);
        $this->assertSame(1, StockCount::count());
    }

    public function test_rejects_a_period_that_is_no_longer_active(): void
    {
        $newer = StockPeriod::create(['name' => 'Jan 2027', 'start_date' => '2027-01-01', 'end_date' => '2027-01-31']);
        $this->period->update(['is_active' => false]);
        $newer->update(['is_active' => true]);

        $this->postJson('/stock-count', $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('stock_period_id');
        $this->assertSame(0, StockCount::count());
    }

    public function test_other_department_requires_a_name(): void
    {
        $this->postJson('/stock-count', $this->payload(['department' => 'other']))
            ->assertStatus(422)->assertJsonValidationErrors('department_other');

        $this->postJson('/stock-count', $this->payload(['department' => 'other', 'department_other' => 'Finance']))
            ->assertOk();
        $this->assertSame('Finance', StockCount::sole()->department_label);
    }

    public function test_rejects_duplicate_products_bad_quantities_and_inactive_products(): void
    {
        $inactive = Product::where('sku', 'FOLD-1')->value('id');

        $this->postJson('/stock-count', $this->payload(['items' => [
            ['product_id' => $this->pen->id,  'quantity' => '5'],
            ['product_id' => $this->pen->id,  'quantity' => '6'],
            ['product_id' => $this->soap->id, 'quantity' => '=2+'],
            ['product_id' => $inactive,       'quantity' => '1'],
            ['product_id' => $this->soap->id + 100, 'quantity' => '=1-5'],
        ]]))
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'items.1.product_id', 'items.2.quantity', 'items.3.product_id',
                'items.4.product_id', 'items.4.quantity',
            ]);

        $this->assertSame(0, StockCount::count());
    }

    public function test_requires_stage_one_fields_and_at_least_one_item(): void
    {
        $this->postJson('/stock-count', $this->payload([
            'officer_name' => '', 'branch_id' => null, 'stock_category' => 'snacks', 'items' => [],
        ]))->assertStatus(422)->assertJsonValidationErrors(['officer_name', 'branch_id', 'stock_category', 'items']);
    }

    // ── Entry history and device-only editing ─────────────────────────

    private function saveCount(array $overrides = []): array
    {
        return $this->postJson('/stock-count', $this->payload($overrides))->assertOk()->json();
    }

    public function test_save_returns_an_edit_key_and_stores_only_its_hash(): void
    {
        $payload = $this->payload();
        $first   = $this->postJson('/stock-count', $payload)->assertOk()->json();

        $this->assertNotEmpty($first['edit_key']);
        $count = StockCount::sole();
        $this->assertSame($first['id'], $count->id);
        $this->assertSame(hash('sha256', $first['edit_key']), $count->edit_key_hash);
        $this->assertNotSame($first['edit_key'], $count->edit_key_hash);

        // A repeated submission gets the same reference but never the key again.
        $again = $this->postJson('/stock-count', $payload)->assertOk()->json();
        $this->assertSame($first['reference'], $again['reference']);
        $this->assertArrayNotHasKey('edit_key', $again);
    }

    public function test_history_lists_active_period_entries_without_quantities(): void
    {
        $older = StockPeriod::create(['name' => 'Old', 'start_date' => '2026-01-01', 'end_date' => '2026-01-31']);
        StockCount::create([
            'stock_period_id' => $older->id, 'branch_id' => $this->branch->id, 'officer_name' => 'Old Officer',
            'department' => 'stores', 'stock_category' => 'toiletries', 'submission_token' => (string) Str::uuid(),
        ]);
        $this->saveCount(['officer_name' => 'First']);
        $this->saveCount(['officer_name' => 'Second']);

        $response = $this->getJson('/stock-count/entries')->assertOk()->assertJsonCount(2);
        $this->assertSame(['Second', 'First'], array_column($response->json(), 'officer_name'));
        $this->assertSame('Main Store', $response->json('0.branch'));
        $this->assertNotNull($response->json('0.created_at'));
        $this->assertStringNotContainsString('quantity', $response->getContent());
        $this->assertStringNotContainsString('edit_key', $response->getContent());
    }

    public function test_entry_and_update_require_the_devices_edit_key(): void
    {
        $saved = $this->saveCount();
        $id    = $saved['id'];

        $this->getJson("/stock-count/entries/$id")->assertForbidden();
        $this->getJson("/stock-count/entries/$id", ['X-Edit-Key' => 'wrong'])->assertForbidden();
        $this->putJson("/stock-count/$id", $this->payload(), ['X-Edit-Key' => 'wrong'])->assertForbidden();

        $this->getJson("/stock-count/entries/$id", ['X-Edit-Key' => $saved['edit_key']])->assertOk()
            ->assertJsonPath('officer_name', 'Kofi Mensah')
            ->assertJsonPath('items.0.product.name', 'Blue Pen')
            ->assertJsonPath('items.0.quantity', '=20+15-5');
    }

    public function test_update_replaces_items_and_keeps_a_revision(): void
    {
        $saved = $this->saveCount();

        $this->putJson("/stock-count/{$saved['id']}", $this->payload([
            'officer_name'   => 'Kofi Mensah Jnr',
            'stock_category' => 'toiletries',
            'items'          => [['product_id' => $this->soap->id, 'quantity' => '=10*3']],
        ]), ['X-Edit-Key' => $saved['edit_key']])
            ->assertOk()
            ->assertJsonPath('reference', $saved['reference'])
            ->assertJsonPath('item_count', 1);

        $count = StockCount::with('items', 'revisions')->sole();
        $this->assertSame('Kofi Mensah Jnr', $count->officer_name);
        $this->assertSame('toiletries', $count->stock_category);
        $this->assertNotNull($count->edited_at);
        $this->assertCount(1, $count->items);
        $this->assertEquals(30, $count->items->first()->total_quantity);

        $this->assertCount(1, $count->revisions);
        $old = $count->revisions->first()->snapshot;
        $this->assertSame('Kofi Mensah', $old['officer_name']);
        $this->assertSame('saleable_stock', $old['stock_category']);
        $this->assertCount(2, $old['items']);
        $this->assertSame('=20+15-5', $old['items'][0]['quantity_input']);

        $this->getJson('/stock-count/entries')->assertJsonPath('0.officer_name', 'Kofi Mensah Jnr')
            ->assertJsonPath('0.edited_at', fn ($v) => $v !== null);
    }

    public function test_update_uses_the_same_validation_as_save(): void
    {
        $saved = $this->saveCount();

        $this->putJson("/stock-count/{$saved['id']}", $this->payload(['items' => [
            ['product_id' => $this->pen->id, 'quantity' => '5'],
            ['product_id' => $this->pen->id, 'quantity' => '=2+'],
        ]]), ['X-Edit-Key' => $saved['edit_key']])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.1.product_id', 'items.1.quantity']);

        $this->assertCount(2, StockCount::sole()->items);
        $this->assertSame(0, StockCount::sole()->revisions()->count());
    }

    public function test_entries_cannot_be_changed_once_the_period_is_no_longer_active(): void
    {
        $saved = $this->saveCount();
        $this->period->update(['is_active' => false]);
        StockPeriod::create(['name' => 'Next', 'start_date' => '2027-01-01', 'end_date' => '2027-01-31', 'is_active' => true]);

        $this->getJson("/stock-count/entries/{$saved['id']}", ['X-Edit-Key' => $saved['edit_key']])->assertForbidden();
        $this->putJson("/stock-count/{$saved['id']}", $this->payload(), ['X-Edit-Key' => $saved['edit_key']])
            ->assertForbidden()
            ->assertJsonPath('message', 'This stock period is closed; entries can no longer be changed.');
        $this->getJson('/stock-count/entries')->assertOk()->assertJsonCount(0);
    }

    public function test_product_searches_do_not_use_up_the_save_limit(): void
    {
        for ($i = 0; $i < 70; $i++) {
            $this->getJson('/stock-count/products?q=pen')->assertOk();
        }

        $this->postJson('/stock-count', $this->payload())->assertOk();
    }
}
