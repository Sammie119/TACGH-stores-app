<?php

namespace App\Services\WooCommerce;

use App\Models\Setting;
use Illuminate\Support\Facades\Log;

/**
 * Settings and triggers for the online shop integration.
 *
 * No cron job or queue worker is used. Work is triggered by code:
 *  - model observers call requestSync(); one product sync then runs after the
 *    response has been sent (app()->terminating), so users are not slowed down;
 *  - the OnlineShopHeartbeat middleware pulls missed orders and runs the daily
 *    full sync after the response of normal staff page loads;
 *  - WooCommerce webhooks deliver orders as they happen.
 */
class OnlineShop
{
    private static bool $syncRequested = false;

    public static function branchId(): ?int
    {
        return self::intSetting('online_shop_branch_id');
    }

    public static function categoryId(): ?int
    {
        return self::intSetting('online_shop_category_id');
    }

    public static function userId(): ?int
    {
        return self::intSetting('online_shop_user_id');
    }

    public static function enabled(): bool
    {
        return (string) setting('online_shop_enabled', '0') === '1';
    }

    public static function configured(): bool
    {
        $c = config('services.woocommerce');

        return !empty($c['url']) && !empty($c['consumer_key']) && !empty($c['consumer_secret'])
            && self::branchId() && self::categoryId() && self::userId();
    }

    /** Enabled in settings and fully configured: background work may run. */
    public static function active(): bool
    {
        return self::enabled() && self::configured();
    }

    /**
     * Ask for one product sync after the current request or command finishes.
     * Called by observers whenever products, categories or Online Shop stock change.
     */
    public static function requestSync(): void
    {
        if (self::$syncRequested || !self::active()) {
            return;
        }
        self::$syncRequested = true;

        app()->terminating(function () {
            self::runPendingSync();
        });
    }

    /** Run the requested sync now (also used by tests). */
    public static function runPendingSync(): void
    {
        if (!self::$syncRequested) {
            return;
        }
        self::$syncRequested = false;

        try {
            app(ProductSync::class)->syncChanged();
        } catch (\Throwable $e) {
            Log::error('Online shop product sync failed: ' . $e->getMessage());
        }
    }

    public static function syncRequested(): bool
    {
        return self::$syncRequested;
    }

    /** Clear a pending request without running it (tests). */
    public static function forgetSyncRequest(): void
    {
        self::$syncRequested = false;
    }

    public static function stamp(string $key, ?\DateTimeInterface $at = null): void
    {
        self::put($key, ($at ?? now())->format('Y-m-d H:i:s'));
    }

    /** Store an internal value (settings rows need a label and group). */
    public static function put(string $key, string $value): void
    {
        Setting::updateOrCreate(['key' => $key], [
            'value' => $value,
            'type'  => 'text',
            'group' => 'online_shop_system',
            'label' => ucfirst(str_replace('_', ' ', $key)),
        ]);
        \Illuminate\Support\Facades\Cache::forget("setting_{$key}");
    }

    private static function intSetting(string $key): ?int
    {
        $value = setting($key);

        return $value ? (int) $value : null;
    }
}
