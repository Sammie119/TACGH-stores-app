<?php

namespace App\Console\Commands;

use App\Services\WooCommerce\OnlineShop;
use App\Services\WooCommerce\ProductSync;
use Illuminate\Console\Command;

class OnlineShopSyncProducts extends Command
{
    protected $signature = 'online-shop:sync-products {--full : Re-link by SKU and resend every product (daily reconciliation)}';

    protected $description = 'Send changed products, prices and Online Shop stock to WooCommerce now';

    public function handle(ProductSync $sync): int
    {
        if (!OnlineShop::configured()) {
            $this->error('Online shop is not configured: run online-shop:setup and set the WOO_* values in .env.');

            return self::FAILURE;
        }

        $stats = $sync->syncChanged(full: (bool) $this->option('full'));

        $this->table(array_keys($stats), [array_values($stats)]);

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
