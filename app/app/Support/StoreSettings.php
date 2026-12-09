<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reads the flat key/value settings rows of one store.
 *
 * Before multi-store support these queries were unscoped, so they returned the
 * rows of whichever store was written last. Every reader now names its store
 * explicitly; callers that have no store in hand fall back to the store the
 * current request belongs to.
 */
class StoreSettings
{
    /**
     * @return array<string, string|null>
     */
    public static function forStore(?int $storeId = null): array
    {
        if (! Schema::hasTable('store_settings')) {
            return [];
        }

        $query = DB::table('store_settings');

        if (Schema::hasColumn('store_settings', 'store_id')) {
            $query->where('store_id', $storeId ?? StoreContext::current());
        }

        return $query->pluck('value', 'key')->all();
    }

    /**
     * Single setting value for one store.
     */
    public static function value(string $key, ?int $storeId = null): ?string
    {
        $settings = self::forStore($storeId);

        return $settings[$key] ?? null;
    }
}
