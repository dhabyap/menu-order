<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts store configuration, menu editing, billing, and team routes to owners.
 */
class EnsureStoreOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('admin');

        abort_unless($admin && $admin->isOwner(), 403, 'Akses khusus pemilik toko.');

        return $next($request);
    }
}
