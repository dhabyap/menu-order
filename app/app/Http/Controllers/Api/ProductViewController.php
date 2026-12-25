<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\CurrentStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Records one "view" per customer session per product per day.
 *
 * The metric is deliberately deduplicated: repeated refreshes by the same
 * visitor must not inflate the popularity ranking. The unique index on
 * (product_id, session_id, view_date) enforces this in the database, and
 * `insertOrIgnore` makes the write atomic so concurrent requests cannot
 * double count.
 */
class ProductViewController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => ['required', 'string', 'max:80'],
        ]);

        // Prefer the browser-generated session id. Fall back to a hashed
        // IP + user agent so the endpoint still degrades safely for clients
        // that do not send the header.
        $sessionId = $request->header('X-Session-ID');

        if (! is_string($sessionId) || $sessionId === '') {
            $sessionId = hash('sha256', $request->ip().'|'.substr((string) $request->header('User-Agent'), 0, 50));
        }

        $product = CurrentStore::table('products')
            ->where('prototype_id', $validated['product_id'])
            ->first(['id']);

        if (! $product) {
            return response()->json(['tracked' => false], 404);
        }

        $inserted = DB::table('product_views')->insertOrIgnore([
            'store_id' => CurrentStore::id(),
            'product_id' => $product->id,
            'session_id' => mb_substr($sessionId, 0, 64),
            'view_date' => now()->toDateString(),
            'count' => 1,
        ]);

        // Only a genuinely new session view moves the legacy lifetime counter,
        // so that number stays meaningful as well.
        if ($inserted === 1) {
            CurrentStore::table('products')->where('id', $product->id)->increment('view_count');
        }

        return response()->json([
            'tracked' => true,
            'counted' => $inserted === 1,
        ], 202);
    }
}
