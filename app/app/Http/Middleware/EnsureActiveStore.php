<?php

namespace App\Http\Middleware;

use App\Support\ActiveStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guarantees every authenticated dashboard request has a valid active store.
 */
class EnsureActiveStore
{
    public function __construct(private readonly ActiveStore $activeStore) {}

    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('admin');

        if (! $admin) {
            return $next($request);
        }

        $storeId = $this->activeStore->id();

        if (! $this->activeStore->canAccess($admin, $storeId)) {
            $fallback = $this->activeStore->accessibleIds($admin)[0] ?? null;

            abort_if($fallback === null, 403, 'Akun ini belum terhubung ke toko mana pun.');

            $this->activeStore->set($fallback);

            return $next($request);
        }

        if (! $request->session()->has(ActiveStore::SESSION_KEY)) {
            $this->activeStore->set($storeId);
        }

        return $next($request);
    }
}
