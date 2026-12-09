<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Support\StoreContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Binds the store named in a public URL to StoreContext for the request.
 *
 * `{store}` is a custom domain when the Host header is one, otherwise the
 * store slug matched by the route pattern. Inactive stores are invisible:
 * their catalog behaves as if it never existed (404).
 */
class ResolveStore
{
    public function handle(Request $request, Closure $next): Response
    {
        $value = (string) $request->route('store');

        $store = Store::query()
            ->where(fn ($query) => $query->where('slug', $value)->orWhere('domain', $value))
            ->where('is_active', true)
            ->first();

        abort_unless($store, 404);

        StoreContext::set($store->id);

        $request->attributes->set('resolved_store', $store);

        try {
            return $next($request);
        } finally {
            // The static store id must not leak into the next request served
            // by this PHP process (queue workers, tests).
            StoreContext::forget();
        }
    }
}
