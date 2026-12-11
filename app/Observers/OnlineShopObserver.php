<?php

namespace App\Observers;

use App\Models\BranchStock;
use App\Services\WooCommerce\OnlineShop;
use Illuminate\Database\Eloquent\Model;

/**
 * Asks for a product sync whenever something the online shop shows changes.
 * Registered for BranchStock, Product and ProductCategory. The sync itself
 * runs once, after the response has been sent (see OnlineShop::requestSync).
 */
class OnlineShopObserver
{
    public function saved(Model $model): void
    {
        $this->changed($model);
    }

    public function deleted(Model $model): void
    {
        $this->changed($model);
    }

    public function restored(Model $model): void
    {
        $this->changed($model);
    }

    private function changed(Model $model): void
    {
        // Only stock of the Online Shop branch is shown online
        if ($model instanceof BranchStock && (int) $model->branch_id !== OnlineShop::branchId()) {
            return;
        }

        OnlineShop::requestSync();
    }
}
