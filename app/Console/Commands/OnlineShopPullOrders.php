<?php

namespace App\Console\Commands;

use App\Models\OnlineOrder;
use App\Services\WooCommerce\OnlineShop;
use App\Services\WooCommerce\OrderImporter;
use Illuminate\Console\Command;

class OnlineShopPullOrders extends Command
{
    protected $signature = 'online-shop:pull-orders';

    protected $description = 'Fetch orders changed in WooCommerce since the last pull and record them';

    public function handle(OrderImporter $importer): int
    {
        if (!OnlineShop::configured()) {
            $this->error('Online shop is not configured: run online-shop:setup and set the WOO_* values in .env.');

            return self::FAILURE;
        }

        $count = $importer->pullRecent();
        $errors = OnlineOrder::withErrors()->whereNull('sale_id')->count();

        $this->info("Processed {$count} order(s). Orders needing attention: {$errors}.");

        return self::SUCCESS;
    }
}
