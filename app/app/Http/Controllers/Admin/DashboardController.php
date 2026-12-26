<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Category;
use App\Models\StoreInvoice;
use App\Services\PlanService;
use App\Services\StoreOverview;
use App\Support\CurrentStore;
use Illuminate\Http\Request;

/**
 * Renders the admin dashboard with catalog, orders, and store summary.
 */
class DashboardController extends Controller
{
    public function index(Request $request, StoreOverview $overview, PlanService $plans)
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
        $store = CurrentStore::get();
        $invoices = StoreInvoice::where('store_id', $store->id)->latest('id')->limit(12)->get();
        $teamMembers = Admin::where('store_id', $store->id)->orderBy('id')->get();

        return view('admin', [
            'products' => $products,
            'orders' => $orders,
            'categories' => $categories,
            'settings' => $settings,
            'overview' => $overview->data(),
            'store' => $store,
            'planSummary' => [
                'effective' => $plans->effectivePlan($store),
                'label' => $plans->statusLabel($store),
                'in_trial' => $plans->inTrial($store),
                'trial_days_left' => $plans->trialDaysLeft($store),
                'product_limit' => $plans->productLimit($store),
                'product_count' => $products->count(),
                'csv_export' => $plans->can($store, 'csv_export'),
                'custom_domain' => $plans->can($store, 'custom_domain'),
                'max_admins' => $plans->maxAdmins($store),
            ],
            'plans' => $plans->all(),
            'invoices' => $invoices,
            'teamMembers' => $teamMembers,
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
