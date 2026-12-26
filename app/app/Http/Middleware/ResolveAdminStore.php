<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Support\CurrentStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The dashboard works on the store of the signed-in admin. Nothing the browser
 * sends can select another one. Platform admins have no store of their own:
 * they work in the one they opened from the platform panel.
 */
class ResolveAdminStore
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('admin');

        if ($admin->isPlatformAdmin()) {
            $store = Store::find($request->session()->get('platform_store_id'));
            CurrentStore::set($store);

            if (! $store) {
                return $request->expectsJson()
                    ? response()->json(['message' => 'Pilih toko dulu di panel platform.'], 409)
                    : redirect()->route('platform.index');
            }
        } else {
            $store = $admin->store()->first();
            CurrentStore::set($store?->active ? $store : null);
            abort_unless($store?->active, 403, 'Toko untuk akun ini tidak aktif.');
        }

        // A tab left open on another store must not save its form into this one.
        $formStore = $request->input('_store');
        abort_if($formStore !== null && (int) $formStore !== $store->id, 409, 'Dashboard ini sudah berpindah toko. Muat ulang halaman lalu coba lagi.');

        return $next($request);
    }
}
