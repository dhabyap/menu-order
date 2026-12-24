<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\CurrentStore;
use Illuminate\Http\Request;

/**
 * Renders the admin dashboard with catalog, orders, and store summary.
 */
class DashboardController extends Controller
{
    public function index(Request $request)
    {
        // Stats are computed in SQL to avoid loading all orders into memory.
        $stats = $this->getStats();

        // Orders: server-side pagination + filters
        $orders = $this->getFilteredOrders($request);

        $products = CurrentStore::table('products')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->select('products.*', 'categories.name as category')
            ->orderBy('products.sort_order')
            ->get();

        $categories = Category::ordered()->get();

        $settings = CurrentStore::settings();

        return view('admin', [
            'products' => $products,
            'orders' => $orders,
            'categories' => $categories,
            'available' => $products->where('available', 1)->count(),
            'unavailable' => $products->where('available', 0)->count(),
            'revenue' => $stats['revenue'],
            'settings' => $settings,
            // Legacy pass-through so existing partials that read $stats still resolve
            'stats' => $stats,
        ]);
    }

    /**
     * Returns the paginated, filtered orders for the "Pesanan" tab.
     * Endpoint: GET /admin/orders/table?page=1&status=...&from=...&to=...&search=...
     */
    public function ordersTable(Request $request)
    {
        $orders = $this->getFilteredOrders($request);
        return view('admin.partials.orders-rows', ['orders' => $orders])->render();
    }

    /**
     * Returns summary stats computed entirely in SQL.
     */
    private function getStats(): array
    {
        return [
            'total_orders' => CurrentStore::table('orders')->count(),
            'revenue' => CurrentStore::table('orders')
                ->where('status', '!=', 'cancelled')
                ->sum('total'),
            'pending' => CurrentStore::table('orders')
                ->where('status', 'pending')
                ->count(),
            'processing' => CurrentStore::table('orders')
                ->where('status', 'processing')
                ->count(),
            'completed' => CurrentStore::table('orders')
                ->where('status', 'completed')
                ->count(),
        ];
    }

    /**
     * Builds the filtered, paginated orders query.
     */
    private function getFilteredOrders(Request $request)
    {
        $query = CurrentStore::table('orders');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($from = $request->query('from')) {
            $query->whereDate('created_at', '>=', $from);
        }

        if ($to = $request->query('to')) {
            $query->whereDate('created_at', '<=', $to);
        }

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%");
            });
        }

        return $query->latest()->paginate(20)->withQueryString();
    }
}
