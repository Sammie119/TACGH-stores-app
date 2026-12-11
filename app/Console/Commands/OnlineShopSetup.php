<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Creates what the online shop integration needs. Safe to run more than once.
 */
class OnlineShopSetup extends Command
{
    protected $signature = 'online-shop:setup';

    protected $description = 'Create the Online Shop branch, the Saleables category, the system user and the online shop settings';

    public function handle(): int
    {
        $branch = Branch::withTrashed()->firstOrCreate(
            ['code' => 'ONLINE'],
            ['name' => 'Online Shop', 'is_active' => true]
        );
        if ($branch->trashed()) {
            $branch->restore();
        }

        // Every product needs a stock row in the new branch, as for other branches
        $missing = Product::whereDoesntHave('stock', fn ($q) => $q->where('branch_id', $branch->id))->pluck('id');
        foreach ($missing as $productId) {
            BranchStock::create([
                'branch_id' => $branch->id, 'product_id' => $productId,
                'quantity' => 0, 'last_updated' => now(),
            ]);
        }

        $category = ProductCategory::withTrashed()->whereNull('parent_id')
            ->whereRaw('LOWER(name) = ?', ['saleables'])->first()
            ?? ProductCategory::create([
                'name' => 'Saleables', 'is_active' => true,
                'description' => 'Products in this category and its sub-categories are listed in the online shop.',
            ]);
        if ($category->trashed()) {
            $category->restore();
        }

        // A user to record online sales against. Marked inactive with an unknown random password.
        $user = User::withTrashed()->firstOrCreate(
            ['email' => 'online-shop@system.local'],
            [
                'name' => 'Online Shop', 'branch_id' => $branch->id, 'is_active' => false,
                'password' => Hash::make(Str::random(64)),
            ]
        );
        if ($user->trashed()) {
            $user->restore();
        }

        $settings = [
            ['online_shop_enabled', '0', 'boolean', 'online_shop', 'Online shop sync',
                'Send products, prices and stock to the online shop and record its orders'],
            ['online_shop_branch_id', (string) $branch->id, 'text', 'online_shop_system', 'Online Shop branch', null],
            ['online_shop_category_id', (string) $category->id, 'text', 'online_shop_system', 'Saleables category', null],
            ['online_shop_user_id', (string) $user->id, 'text', 'online_shop_system', 'Online Shop system user', null],
        ];
        foreach ($settings as [$key, $value, $type, $group, $label, $description]) {
            $existing = Setting::where('key', $key)->first();
            Setting::updateOrCreate(['key' => $key], [
                // Keep the on/off choice if it was already made
                'value'       => $key === 'online_shop_enabled' && $existing ? $existing->value : $value,
                'type'        => $type,
                'group'       => $group,
                'label'       => $label,
                'description' => $description,
            ]);
        }
        Setting::clearCache();

        $this->info("Online Shop branch: #{$branch->id} ({$branch->code}), {$missing->count()} stock rows added");
        $this->info("Saleables category: #{$category->id}");
        $this->info("System user: #{$user->id} ({$user->email})");

        if (!config('services.woocommerce.url') || !config('services.woocommerce.consumer_key')) {
            $this->warn('WooCommerce is not configured yet: set WOO_URL, WOO_CONSUMER_KEY, WOO_CONSUMER_SECRET and WOO_WEBHOOK_SECRET in .env.');
        }
        $this->line('Turn the sync on in Settings → Online shop when WooCommerce is ready.');

        return self::SUCCESS;
    }
}
