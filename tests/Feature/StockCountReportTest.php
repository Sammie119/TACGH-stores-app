<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StockCount;
use App\Models\StockPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StockCountReportTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;
    private Branch $tower;
    private StockPeriod $period;
    private Product $pen;
    private Product $soap;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['view reports', 'view stores stock counts', 'view audit stock counts'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        Role::firstOrCreate(['name' => 'super_admin']);
        Role::firstOrCreate(['name' => 'general_manager'])->givePermissionTo(['view reports', 'view stores stock counts']);
        Role::firstOrCreate(['name' => 'branch_admin'])->givePermissionTo(['view reports', 'view stores stock counts']);
        Role::firstOrCreate(['name' => 'auditor'])->givePermissionTo(['view reports', 'view audit stock counts']);
        Role::firstOrCreate(['name' => 'sales_officer'])->givePermissionTo(['view reports']);

        $this->main   = Branch::create(['name' => 'Main Store', 'code' => 'MAIN', 'is_active' => true]);
        $this->tower  = Branch::create(['name' => 'Tower Store', 'code' => 'TOWER', 'is_active' => true]);
        $this->period = StockPeriod::create(['name' => 'Year-end 2026', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'is_active' => true]);

        $cat = ProductCategory::create(['name' => 'General', 'is_active' => true]);
        $make = fn ($name, $sku) => Product::create([
            'name' => $name, 'sku' => $sku, 'category_id' => $cat->id, 'unit' => 'piece',
            'cost_price' => 1, 'selling_price' => 2, 'is_active' => true,
        ]);
        $this->pen  = $make('Blue Pen', 'PEN-1');
        $this->soap = $make('Bath Soap', 'SOAP-1');

        // Stores: Kofi counts twice at Main (sums), Ama once at Main, Kofi once at Tower (toiletries).
        $this->addCount('Kofi', 'stores', $this->main, 'saleable_stock', [[$this->pen, 10], [$this->soap, 4]]);
        $this->addCount('Kofi', 'stores', $this->main, 'saleable_stock', [[$this->pen, 5]]);
        $this->addCount('Ama', 'stores', $this->main, 'saleable_stock', [[$this->pen, 14]]);
        $this->addCount('Kofi', 'stores', $this->tower, 'toiletries', [[$this->soap, 7]]);
        // Audit and Other.
        $this->addCount('Esi', 'audit', $this->main, 'saleable_stock', [[$this->pen, 15]]);
        $this->addCount('Yaw', 'other', $this->main, 'office_stationery', [[$this->pen, 3]], 'Finance');
        // Another period: must never appear.
        $old = StockPeriod::create(['name' => 'Mid-year', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']);
        $this->addCount('Kofi', 'stores', $this->main, 'saleable_stock', [[$this->pen, 999]], null, $old);
    }

    private function addCount(string $officer, string $dept, Branch $branch, string $category, array $items, ?string $other = null, ?StockPeriod $period = null): void
    {
        $count = StockCount::create([
            'stock_period_id' => ($period ?? $this->period)->id, 'branch_id' => $branch->id,
            'officer_name' => $officer, 'department' => $dept, 'department_other' => $other,
            'stock_category' => $category, 'submission_token' => (string) Str::uuid(),
        ]);
        foreach ($items as [$product, $qty]) {
            $count->items()->create(['product_id' => $product->id, 'quantity_input' => (string) $qty, 'total_quantity' => $qty]);
        }
    }

    private function user(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@example.com',
            'password' => bcrypt('x'), 'is_active' => true, 'branch_id' => $this->main->id,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function url(array $query = [], string $route = 'reports.stock-counts'): string
    {
        return route($route, $query + ['stock_period_id' => $this->period->id, 'generate' => 1]);
    }

    public function test_general_manager_sees_stores_and_other_but_not_audit(): void
    {
        $gm = $this->user('general_manager');

        $this->actingAs($gm)->get(route('reports.stock-counts'))->assertOk()
            ->assertSee('<option value="stores"', false)
            ->assertSee('<option value="other"', false)
            ->assertDontSee('<option value="audit"', false);

        $this->actingAs($gm)->get($this->url(['department' => 'audit']))->assertForbidden();
        $this->actingAs($gm)->get($this->url(['department' => 'other']))->assertOk()->assertSee('Finance');
        $this->actingAs($this->user('branch_admin'))->get($this->url(['department' => 'stores']))->assertOk();
    }

    public function test_auditor_sees_audit_and_other_but_not_stores(): void
    {
        $auditor = $this->user('auditor');

        $this->actingAs($auditor)->get($this->url(['department' => 'audit']))->assertOk()->assertSee('Esi');
        $this->actingAs($auditor)->get($this->url(['department' => 'other']))->assertOk();
        $this->actingAs($auditor)->get($this->url(['department' => 'stores']))->assertForbidden();
        $this->actingAs($auditor)->get($this->url(['department' => 'stores'], 'reports.stock-counts.pdf'))->assertForbidden();
    }

    public function test_users_without_either_permission_are_refused(): void
    {
        $sales = $this->user('sales_officer');

        $this->actingAs($sales)->get(route('reports.stock-counts'))->assertForbidden();
        $this->actingAs($sales)->get($this->url([], 'reports.stock-counts.excel'))->assertForbidden();
        $this->actingAs($sales)->get(route('reports.index'))->assertOk()->assertDontSee('Stock Count report');
        $this->actingAs($this->user('auditor'))->get(route('reports.index'))->assertSee('Stock Count report');
    }

    public function test_all_officers_shows_a_column_per_officer_and_totals(): void
    {
        $this->actingAs($this->user('super_admin'));

        $data = $this->get($this->url(['department' => 'stores', 'branch_id' => $this->main->id]))
            ->assertOk()->viewData('data');

        $this->assertTrue($data['allOfficers']);
        $this->assertSame(['Ama', 'Kofi'], $data['officers']);
        $rows = collect($data['rows'])->keyBy('name');
        // Blue Pen: Ama 14, Kofi 10 + 5 = 15 → total 29. Bath Soap: Kofi 4.
        $this->assertEquals([14, 15], $rows['Blue Pen']['quantities']);
        $this->assertEquals(29, $rows['Blue Pen']['total']);
        $this->assertEquals([0, 4], $rows['Bath Soap']['quantities']);
        $this->assertEquals([14, 19], $data['columnTotals']);
        $this->assertEquals(33, $data['grandTotal']);
        $this->assertSame(3, $data['summary']['submissions']);
    }

    public function test_filters_by_officer_location_and_category(): void
    {
        $this->actingAs($this->user('super_admin'));

        $single = $this->get($this->url(['department' => 'stores', 'officer' => 'Kofi']))->viewData('data');
        $this->assertFalse($single['allOfficers']);
        $rows = collect($single['rows'])->keyBy('name');
        $this->assertEquals(15, $rows['Blue Pen']['total']);       // both Main counts, not the old period's 999
        $this->assertEquals(11, $rows['Bath Soap']['total']);      // 4 at Main + 7 at Tower

        $tower = $this->get($this->url(['department' => 'stores', 'branch_id' => $this->tower->id]))->viewData('data');
        $this->assertSame(['Kofi'], $tower['officers']);
        $this->assertEquals(7, $tower['grandTotal']);

        $toiletries = $this->get($this->url(['department' => 'stores', 'stock_category' => 'toiletries']))->viewData('data');
        $this->assertEquals(7, $toiletries['grandTotal']);

        $this->getJson(route('reports.stock-counts.officers', ['stock_period_id' => $this->period->id, 'department' => 'stores']))
            ->assertOk()->assertExactJson(['Ama', 'Kofi']);
    }

    public function test_results_appear_only_after_generate(): void
    {
        $this->actingAs($this->user('super_admin'))
            ->get(route('reports.stock-counts', ['stock_period_id' => $this->period->id, 'department' => 'stores']))
            ->assertOk()->assertViewHas('data', null)->assertSee('click');
    }

    public function test_print_pdf_and_excel_outputs(): void
    {
        $this->actingAs($this->user('general_manager'));
        $query = ['department' => 'stores'];

        $this->get($this->url($query, 'reports.stock-counts.print'))->assertOk()
            ->assertSee('STOCK COUNT REPORT')->assertSee('Kofi')->assertSee('window.print', false);

        $pdf = $this->get($this->url($query, 'reports.stock-counts.pdf'))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));

        $excel = $this->get($this->url($query, 'reports.stock-counts.excel'))->assertOk();
        $this->assertStringContainsString('spreadsheetml', $excel->headers->get('content-type'));
    }
}
