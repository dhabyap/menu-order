<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\StoreOverview;
use App\Support\CurrentStore;
use Illuminate\Http\Request;

/**
 * Renders the admin dashboard with catalog, orders, and store summary.
 */
class DashboardController extends Controller
{
    public function index(Request $request, StoreOverview $overview)
    {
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
            'settings' => $settings,
            'overview' => $overview->data(),
        ]);
    }

    /**
     * The first tab on its own, fetched again whenever orders change.
     */
    public function overview(StoreOverview $overview)
    {
        return response()->view('admin.partials.overview', ['overview' => $overview->data()]);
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
