<?php

namespace App\Support;

use App\Models\Store;

/**
 * The store a public (customer-facing) request belongs to.
 *
 * Defaults to the single store of a legacy installation. The per-slug catalog
 * routes set it before the request reaches any service, so checkout, delivery
 * quotes and settings reads all use the store the customer is browsing.
 */
class StoreContext
{
    private static ?int $storeId = null;

    public static function set(?int $storeId): void
    {
        self::$storeId = $storeId;
    }

    public static function id(): int
    {
        return self::$storeId ?? Store::DEFAULT_ID;
    }

    /**
     * Store for whatever request is currently being served.
     *
     * Dashboard requests follow the admin's store switcher; everything else
     * follows the store the URL resolved to (the default store until the
     * per-slug routes set one).
     */
    public static function current(): int
    {
        if (auth('admin')->check() && request()->is('admin', 'admin/*')) {
            return app(ActiveStore::class)->id();
        }

        return self::id();
    }

    /**
     * Store model resolved from the URL, when this is a public store route.
     */
    public static function model(): ?Store
    {
        $store = request()->attributes->get('resolved_store');

        return $store instanceof Store ? $store : null;
    }

    public static function forget(): void
    {
        self::$storeId = null;
    }
}
