<?php

namespace App\Http\Middleware;

use App\Services\WooCommerce\OnlineShop;
use App\Services\WooCommerce\OrderImporter;
use App\Services\WooCommerce\ProductSync;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs the online shop's periodic work without a cron job.
 *
 * After the response of a logged-in staff page load has been sent:
 *  - pulls orders modified in WooCommerce, at most once every 10 minutes
 *    (a safety net for missed webhooks);
 *  - runs the full product reconciliation once a day.
 */
class OnlineShopHeartbeat
{
    private const PULL_EVERY_MINUTES = 10;

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (!$request->user() || !OnlineShop::active()) {
            return;
        }

        if ($this->due('online_shop_last_order_pull_at', now()->subMinutes(self::PULL_EVERY_MINUTES))
            && Cache::add('online-shop:pull-running', true, now()->addMinutes(self::PULL_EVERY_MINUTES))) {
            try {
                app(OrderImporter::class)->pullRecent();
            } catch (\Throwable $e) {
                Log::warning('Online shop order pull failed: ' . $e->getMessage());
            }
        }

        if ($this->due('online_shop_last_full_sync_at', now()->startOfDay())
            && Cache::add('online-shop:full-sync-running', true, now()->addHour())) {
            try {
                app(ProductSync::class)->syncChanged(full: true);
            } catch (\Throwable $e) {
                Log::warning('Online shop daily sync failed: ' . $e->getMessage());
            }
        }
    }

    /** True when the stamped time is missing or earlier than $threshold. */
    private function due(string $key, Carbon $threshold): bool
    {
        $last = setting($key);

        return !$last || Carbon::parse($last)->lt($threshold);
    }
}
