<?php

namespace App\Support;

use App\Models\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Forwards addresses without a store name to the store they belong to.
 */
class LegacyStoreRedirect
{
    public static function to(Request $request, string $path, ?Store $store = null): RedirectResponse
    {
        $store ??= Store::default();
        abort_unless($store, 404);

        $query = $request->getQueryString();

        return redirect($store->url($path).($query ? "?{$query}" : ''));
    }

    public static function toOrder(Request $request, string $path, string $token): RedirectResponse
    {
        // The one lookup across stores: only the private token itself matches.
        $storeId = DB::table('orders')->where('tracking_token_hash', hash('sha256', $token))->value('store_id');
        $store = Store::query()->where('active', true)->find($storeId);

        return self::to($request, $path.rawurlencode($token), $store);
    }
}
