<?php

namespace App\Services\WooCommerce;

use App\Models\BranchStock;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pushes products, prices and Online Shop branch stock to WooCommerce (SRS FR-31, FR-33).
 *
 * Listed online: active products in the "Saleables" category or any of its
 * sub-categories. Sub-categories become shop categories. New products are
 * created as drafts. Products that stop qualifying are unpublished (draft).
 *
 * Change detection: each product's payload is hashed and compared with the
 * hash WooCommerce last accepted (products.woo_synced_hash). Only changed
 * products are sent, so every way stock can change is caught, and failed
 * pushes are retried on the next run because their hash is left unchanged.
 *
 * Sync columns are written with DB::table() so model observers do not fire
 * and trigger another sync.
 */
class ProductSync
{
    private const BATCH = 100;

    private array $stats = ['created' => 0, 'updated' => 0, 'unlisted' => 0, 'linked' => 0, 'failed' => 0];

    public function __construct(private WooClient $woo) {}

    /**
     * Send every product whose data changed since the last successful push.
     * With $full, first re-link by SKU, refresh category names and resend
     * everything (the daily reconciliation).
     */
    public function syncChanged(bool $full = false): array
    {
        try {
            return Cache::lock('online-shop:product-sync', 600)->block(60, function () use ($full) {
                return $this->run($full);
            });
        } catch (LockTimeoutException) {
            Log::warning('Online shop product sync skipped: another sync is still running.');

            return $this->stats;
        }
    }

    private function run(bool $full): array
    {
        $root = ProductCategory::find(OnlineShop::categoryId());
        if (!$root || !OnlineShop::branchId()) {
            return $this->stats;
        }

        $eligibleCategoryIds = array_map('intval', $root->getAllDescendantIds());
        $categoryMap = $this->syncCategories($root, $full);

        if ($full) {
            $this->linkExistingBySku();
            DB::table('products')->update(['woo_synced_hash' => null]);
        }

        $stock = BranchStock::where('branch_id', OnlineShop::branchId())
            ->pluck('quantity', 'product_id');

        // Eligible products plus every linked product (which may need unlisting)
        $products = Product::withTrashed()
            ->where(function ($q) use ($eligibleCategoryIds) {
                $q->where(function ($e) use ($eligibleCategoryIds) {
                    $e->whereIn('category_id', $eligibleCategoryIds)
                        ->where('is_active', true)
                        ->whereNull('deleted_at');
                })->orWhereNotNull('woo_product_id');
            })
            ->get();

        $creates = [];          // [product, payload, hash]
        $updates = [];          // [product, payload, hash]

        foreach ($products as $product) {
            $eligible = !$product->trashed() && $product->is_active
                && in_array((int) $product->category_id, $eligibleCategoryIds);

            [$payload, $hash] = $eligible
                ? $this->listedPayload($product, (float) ($stock[$product->id] ?? 0), $categoryMap, $root->id)
                : $this->unlistedPayload($product);

            if ($hash === $product->woo_synced_hash) {
                continue;
            }

            if (!$product->woo_product_id) {
                if (!$eligible) {
                    continue; // never listed, nothing to unlist
                }
                $linked = $this->linkBySku($product);
                if ($linked === null) {
                    continue; // lookup failed: try again next run rather than risk a duplicate
                }
                if ($linked) {
                    [$payload, $hash] = $this->listedPayload($product, (float) ($stock[$product->id] ?? 0), $categoryMap, $root->id);
                    $updates[] = [$product, $payload, $hash];
                } else {
                    $creates[] = [$product, $payload + ['type' => 'simple', 'status' => 'draft'], $hash];
                }
                continue;
            }

            $updates[] = [$product, $payload, $hash];
        }

        $this->sendCreates($creates);
        $this->sendUpdates($updates);

        OnlineShop::stamp('online_shop_last_sync_at');
        if ($full) {
            OnlineShop::stamp('online_shop_last_full_sync_at');
        }

        if (array_sum($this->stats) > 0) {
            Log::info('Online shop product sync', $this->stats);
        }

        return $this->stats;
    }

    // ── Payloads ────────────────────────────────────────────────────────

    private function listedPayload(Product $product, float $quantity, array $categoryMap, int $rootId): array
    {
        $isVariation = (bool) $product->woo_parent_id;

        $payload = [
            'sku'            => $product->sku,
            'regular_price'  => number_format((float) $product->selling_price, 2, '.', ''),
            'manage_stock'   => true,
            // WooCommerce counts whole units; kg/litre quantities are rounded down
            'stock_quantity' => max(0, (int) floor($quantity)),
            'backorders'     => 'no',
        ];

        if (!$isVariation) {
            $payload['name']        = $product->name;
            $payload['description'] = (string) $product->description;
            $wooCategory = (int) $product->category_id !== $rootId ? ($categoryMap[(int) $product->category_id] ?? null) : null;
            $payload['categories']  = $wooCategory ? [['id' => $wooCategory]] : [];
        } else {
            // A variation that was unlisted (private) is enabled again
            $payload['status'] = 'publish';
        }

        $hash = hash('sha256', json_encode([$payload, $product->image, 'listed']));

        // Upload the image only when it changed since the last accepted push
        if ($product->image && $product->image !== $product->woo_image) {
            $src = $this->imageUrl($product->image);
            if ($isVariation) {
                $payload['image'] = ['src' => $src];
            } else {
                $payload['images'] = [['src' => $src]];
            }
        }

        return [$payload, $hash];
    }

    private function unlistedPayload(Product $product): array
    {
        // Variations have no "draft" status; "private" disables them
        $payload = ['status' => $product->woo_parent_id ? 'private' : 'draft'];

        return [$payload, hash('sha256', json_encode([$payload, 'unlisted']))];
    }

    private function imageUrl(string $path): string
    {
        $relative = str_starts_with($path, 'uploads/') ? $path : 'storage/' . ltrim($path, '/');

        return rtrim((string) config('app.url'), '/') . '/' . $relative;
    }

    // ── Sending ─────────────────────────────────────────────────────────

    private function sendCreates(array $creates): void
    {
        foreach (array_chunk($creates, self::BATCH) as $chunk) {
            try {
                $result = $this->woo->batchProducts(create: array_column($chunk, 1));
            } catch (\Throwable $e) {
                $this->failed(count($chunk), 'create', $e);
                continue;
            }

            foreach ($chunk as $i => [$product, $payload, $hash]) {
                $item = $result['create'][$i] ?? null;

                if (!$item || isset($item['error'])) {
                    // Duplicate SKU: WooCommerce reports the existing product; link it for next time
                    $existing = $item['error']['data']['resource_id'] ?? null;
                    if ($existing) {
                        $this->markLinked($product, (int) $existing, null);
                    }
                    $this->failed(1, "create {$product->sku}", $item['error']['message'] ?? 'no result');
                    continue;
                }

                $this->markSynced($product, $hash, (int) $item['id']);
                $this->stats['created']++;
            }
        }
    }

    private function sendUpdates(array $updates): void
    {
        // Products go to products/batch, variations to their parent's variations/batch
        $groups = [];
        foreach ($updates as $u) {
            $groups[$u[0]->woo_parent_id ?: 0][] = $u;
        }

        foreach ($groups as $parentId => $items) {
            foreach (array_chunk($items, self::BATCH) as $chunk) {
                $payloads = array_map(
                    fn ($u) => ['id' => (int) $u[0]->woo_product_id] + $u[1],
                    $chunk
                );

                try {
                    $result = $parentId
                        ? $this->woo->batchVariations($parentId, $payloads)
                        : $this->woo->batchProducts(update: $payloads);
                } catch (\Throwable $e) {
                    $this->failed(count($chunk), 'update', $e);
                    continue;
                }

                $byId = collect($result['update'] ?? [])->keyBy('id');

                foreach ($chunk as [$product, $payload, $hash]) {
                    $item = $byId->get((int) $product->woo_product_id);

                    if (!$item || isset($item['error'])) {
                        $this->failed(1, "update {$product->sku}", $item['error']['message'] ?? 'no result');
                        continue;
                    }

                    $this->markSynced($product, $hash);
                    $isUnlist = isset($payload['status']) && in_array($payload['status'], ['draft', 'private'], true);
                    $this->stats[$isUnlist ? 'unlisted' : 'updated']++;
                }
            }
        }
    }

    // ── Linking ─────────────────────────────────────────────────────────

    /**
     * Link a product that already exists in WooCommerce with the same SKU.
     * Returns true if linked, false if not found, null if the lookup failed.
     */
    private function linkBySku(Product $product): ?bool
    {
        try {
            $found = $this->woo->findBySku($product->sku);
        } catch (\Throwable $e) {
            $this->failed(1, "lookup {$product->sku}", $e);

            return null;
        }

        if (!$found) {
            return false;
        }

        $parent = (int) ($found['parent_id'] ?? 0);
        $this->markLinked($product, (int) $found['id'], $parent ?: null);

        return true;
    }

    /** Full sync: link every WooCommerce product whose SKU matches an unlinked product here. */
    private function linkExistingBySku(): void
    {
        $page = 1;
        do {
            try {
                $items = $this->woo->products($page);
            } catch (\Throwable $e) {
                $this->failed(0, 'list products', $e);

                return;
            }

            foreach ($items as $item) {
                if (empty($item['sku'])) {
                    continue;
                }
                $product = Product::withTrashed()->where('sku', $item['sku'])->whereNull('woo_product_id')->first();
                if ($product) {
                    $this->markLinked($product, (int) $item['id'], null);
                }
            }
            $page++;
        } while (count($items) === 100);
    }

    private function markLinked(Product $product, int $wooId, ?int $parentId): void
    {
        DB::table('products')->where('id', $product->id)->update([
            'woo_product_id' => $wooId,
            'woo_parent_id'  => $parentId,
        ]);
        $product->woo_product_id = $wooId;
        $product->woo_parent_id  = $parentId;
        $this->stats['linked']++;
    }

    private function markSynced(Product $product, string $hash, ?int $wooId = null): void
    {
        $values = [
            'woo_synced_hash' => $hash,
            'woo_synced_at'   => now(),
            'woo_image'       => $product->image,
        ];
        if ($wooId) {
            $values['woo_product_id'] = $wooId;
        }
        DB::table('products')->where('id', $product->id)->update($values);
    }

    // ── Categories ──────────────────────────────────────────────────────

    /**
     * Make sure every active sub-category of Saleables exists in WooCommerce.
     * Returns [local category id => WooCommerce category id].
     */
    private function syncCategories(ProductCategory $root, bool $refreshNames): array
    {
        $map = [];
        $queue = [[$root, null]]; // [category, parent's WooCommerce id]

        while ($queue) {
            [$category, $wooParent] = array_shift($queue);

            foreach ($category->children as $child) {
                $wooId = $child->woo_category_id;

                try {
                    if (!$wooId) {
                        $wooId = $this->woo->createCategory($child->name, $wooParent);
                        DB::table('product_categories')->where('id', $child->id)->update(['woo_category_id' => $wooId]);
                    } elseif ($refreshNames) {
                        $this->woo->updateCategory($wooId, $child->name);
                    }
                } catch (\Throwable $e) {
                    $this->failed(0, "category {$child->name}", $e);
                }

                if ($wooId) {
                    $map[(int) $child->id] = (int) $wooId;
                }
                $queue[] = [$child, $wooId ?: null];
            }
        }

        return $map;
    }

    private function failed(int $count, string $what, mixed $error): void
    {
        $this->stats['failed'] += $count;
        $message = $error instanceof \Throwable ? $error->getMessage() : (string) $error;
        Log::warning("Online shop sync failed ({$what}): {$message}");
    }
}
