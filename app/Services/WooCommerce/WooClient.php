<?php

namespace App\Services\WooCommerce;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper around the WooCommerce REST API (wc/v3).
 * Throws RequestException on HTTP errors and ConnectionException when unreachable.
 */
class WooClient
{
    private function http(): PendingRequest
    {
        $c = config('services.woocommerce');

        return Http::baseUrl(rtrim((string) $c['url'], '/') . '/wp-json/wc/v3/')
            ->withBasicAuth((string) $c['consumer_key'], (string) $c['consumer_secret'])
            ->acceptJson()
            ->asJson()
            ->timeout($c['timeout'] ?? 20)
            // Retry only when the shop could not be reached, never on 4xx/5xx replies.
            // throw: false so callers decide how to handle error replies (they call ->throw()).
            ->retry(3, 500, fn ($e) => $e instanceof ConnectionException, throw: false);
    }

    /** Find a product by SKU. Returns the product array or null. */
    public function findBySku(string $sku): ?array
    {
        $found = $this->get('products', ['sku' => $sku, 'status' => 'any', 'per_page' => 1]);

        return $found[0] ?? null;
    }

    /** Batch create/update products (max 100 per call). */
    public function batchProducts(array $create = [], array $update = []): array
    {
        return $this->post('products/batch', array_filter([
            'create' => $create,
            'update' => $update,
        ]));
    }

    /** Batch update the variations of one variable product. */
    public function batchVariations(int $parentId, array $update): array
    {
        return $this->post("products/{$parentId}/variations/batch", ['update' => $update]);
    }

    /**
     * Create a product category, or return the existing one with the same name.
     * Returns the WooCommerce category id.
     */
    public function createCategory(string $name, ?int $parentId = null): int
    {
        $response = $this->http()->post('products/categories', array_filter([
            'name'   => $name,
            'parent' => $parentId,
        ]));

        // WooCommerce answers 400 "term_exists" with the existing id
        $existingId = $response->json('data.resource_id');
        if ($response->status() === 400 && $existingId) {
            return (int) $existingId;
        }

        $response->throw();

        return (int) $response->json('id');
    }

    public function updateCategory(int $id, string $name): void
    {
        $this->http()->put("products/categories/{$id}", ['name' => $name])->throw();
    }

    /** One page of products (any status). */
    public function products(int $page, int $perPage = 100): array
    {
        return $this->get('products', ['page' => $page, 'per_page' => $perPage, 'status' => 'any']);
    }

    /** Orders modified after the given ISO-8601 time, oldest first, one page. */
    public function ordersModifiedAfter(string $after, int $page, int $perPage = 50): array
    {
        return $this->get('orders', [
            'modified_after' => $after,
            'orderby'        => 'modified',
            'order'          => 'asc',
            'page'           => $page,
            'per_page'       => $perPage,
        ]);
    }

    public function order(int $id): array
    {
        return $this->get("orders/{$id}");
    }

    public function refunds(int $orderId): array
    {
        return $this->get("orders/{$orderId}/refunds");
    }

    private function get(string $path, array $query = []): array
    {
        return $this->http()->get($path, $query)->throw()->json() ?? [];
    }

    private function post(string $path, array $body): array
    {
        return $this->http()->post($path, $body)->throw()->json() ?? [];
    }
}
