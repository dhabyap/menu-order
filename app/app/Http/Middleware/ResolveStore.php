<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Support\CurrentStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the store from the first path segment. Addresses without one belong
 * to the default store.
 */
class ResolveStore
{
    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->route('store');
        $store = $slug === null
            ? (Store::resolveFromHost($request->getHost()) ?? Store::default())
            : Store::query()->where('slug', $slug)->where('active', true)->first();

        CurrentStore::set($store);
        abort_unless($store, 404);

        // Controllers take their own arguments by position.
        $request->route()->forgetParameter('store');

        return $next($request);
    }
}
