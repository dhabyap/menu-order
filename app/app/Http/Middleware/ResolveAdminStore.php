<?php

namespace App\Http\Middleware;

use App\Support\CurrentStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The dashboard always works on the store of the signed-in admin. Nothing the
 * browser sends can select another one.
 */
class ResolveAdminStore
{
    public function handle(Request $request, Closure $next): Response
    {
        $store = $request->user('admin')?->store;

        CurrentStore::set($store?->active ? $store : null);
        abort_unless($store?->active, 403, 'Toko untuk akun ini tidak aktif.');

        return $next($request);
    }
}
