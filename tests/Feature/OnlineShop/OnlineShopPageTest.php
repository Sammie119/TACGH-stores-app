<?php

namespace Tests\Feature\OnlineShop;

use App\Models\OnlineOrder;
use App\Models\User;
use Spatie\Permission\Models\Role;

class OnlineShopPageTest extends OnlineShopTestCase
{
    private function user(bool $superAdmin): User
    {
        $user = User::create([
            'name' => 'Admin', 'email' => uniqid() . '@example.com', 'password' => bcrypt('x'),
            'is_active' => true, 'branch_id' => $this->other->id,
        ]);
        if ($superAdmin) {
            $user->assignRole(Role::firstOrCreate(['name' => 'super_admin']));
        }

        return $user;
    }

    public function test_super_admin_sees_the_page_with_failed_orders(): void
    {
        OnlineOrder::create(['woo_order_id' => 55, 'woo_order_number' => '55', 'error' => 'Unknown SKU "X"']);

        $this->actingAs($this->user(true))
            ->get('/online-shop')
            ->assertOk()
            ->assertSee('Online Shop')
            ->assertSee('#55')
            ->assertSee('Unknown SKU');
    }

    public function test_other_users_are_refused(): void
    {
        $this->actingAs($this->user(false))->get('/online-shop')->assertForbidden();
    }

    public function test_notifications_list_failed_online_orders_for_super_admins(): void
    {
        OnlineOrder::create(['woo_order_id' => 56, 'woo_order_number' => '56', 'error' => 'No active financial year']);

        $this->actingAs($this->user(true))
            ->getJson('/notifications')
            ->assertOk()
            ->assertJsonPath('online_order_errors.0.woo_order_number', '56');
    }

    public function test_sync_button_runs_a_full_sync(): void
    {
        $this->product('DRK-1', $this->drinks, 10, 3);

        $this->actingAs($this->user(true))
            ->from('/online-shop')
            ->post('/online-shop/sync')
            ->assertRedirect('/online-shop')
            ->assertSessionHas('success');

        $this->assertNotNull(\App\Models\Product::where('sku', 'DRK-1')->value('woo_product_id'));
    }
}
