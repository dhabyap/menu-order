<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Store;
use App\Models\StoreApplication;
use App\Services\EventLogger;
use App\Services\StoreProvisioner;
use App\Support\OrderStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The platform admin's view over all stores.
 */
class StoreController extends Controller
{
    public function __construct(private readonly StoreProvisioner $provisioner) {}

    public function index(Request $request)
    {
        $since = now()->subDays(30);
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $storesQuery = Store::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%");
                });
            })
            ->when($status === 'active', fn ($q) => $q->where('active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('active', false))
            ->when($status === 'hidden', fn ($q) => $q->where('show_on_landing', false));

        $stores = $storesQuery->orderBy('id')->paginate(15)->withQueryString();
        $storeIds = $stores->getCollection()->modelKeys();

        $orders = $storeIds === []
            ? collect()
            : DB::table('orders')
                ->whereIn('store_id', $storeIds)
                ->selectRaw('store_id, count(*) as total, max(created_at) as last_order')
                ->selectRaw('sum(case when created_at >= ? then 1 else 0 end) as recent', [$since])
                ->selectRaw('sum(case when created_at >= ? and status != ? then total else 0 end) as recent_value', [$since, OrderStatus::CANCELLED])
                ->groupBy('store_id')
                ->get()
                ->keyBy('store_id');

        $products = $storeIds === []
            ? collect()
            : DB::table('products')
                ->whereIn('store_id', $storeIds)
                ->selectRaw('store_id, count(*) as total')
                ->groupBy('store_id')
                ->pluck('total', 'store_id');

        $withoutWhatsApp = $storeIds === []
            ? []
            : Store::whereIn('id', $storeIds)
                ->whereNotIn('id', DB::table('store_settings')->where('key', 'whatsapp')->where('value', '!=', '')->select('store_id'))
                ->pluck('id')
                ->all();

        $application = StoreApplication::where('status', 'new')->find($request->integer('pengajuan'));

        return view('platform.index', [
            'stores' => $stores,
            'activeStoreCount' => Store::where('active', true)->count(),
            'recentOrdersTotal' => DB::table('orders')->where('created_at', '>=', $since)->count(),
            'orders' => $orders,
            'products' => $products,
            'withoutWhatsApp' => $withoutWhatsApp,
            'search' => $search,
            'status' => $status,
            'applications' => StoreApplication::where('status', 'new')->latest()->get(),
            'application' => $application,
            'suggestedSlug' => $application ? Str::limit(Str::slug($application->store_name), 60, '') : '',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validateWithBag('create', StoreProvisioner::rules(), StoreProvisioner::messages());

        [$store, $password] = $this->provisioner->create($data);

        StoreApplication::where('status', 'new')
            ->whereKey($request->integer('application_id'))
            ->update(['status' => 'done', 'store_id' => $store->id]);

        EventLogger::success('platform.store_created', ['subject_type' => 'store', 'subject_id' => $store->id, 'slug' => $store->slug]);

        return redirect()->route('platform.stores.show', $store)
            ->with('credentials', $this->credentials($store, $data['email'], $password, $data['whatsapp'] ?? null))
            ->with('success', "Toko {$store->name} siap dipakai.");
    }

    public function show(Store $store)
    {
        return view('platform.store', [
            'store' => $store,
            'admins' => Admin::where('store_id', $store->id)->orderBy('id')->get(),
            'productCount' => DB::table('products')->where('store_id', $store->id)->count(),
            'orderCount' => DB::table('orders')->where('store_id', $store->id)->count(),
        ]);
    }

    public function update(Request $request, Store $store): RedirectResponse
    {
        $data = $request->validate(['slug' => StoreProvisioner::slugRules($store)], StoreProvisioner::messages());
        $store->update([
            'slug' => $data['slug'],
            'active' => $request->boolean('active'),
            'show_on_landing' => $request->boolean('show_on_landing'),
        ]);

        EventLogger::success('platform.store_updated', [
            'subject_type' => 'store',
            'subject_id' => $store->id,
            'slug' => $store->slug,
            'active' => $store->active,
            'show_on_landing' => $store->show_on_landing,
        ]);

        return back()->with('success', 'Perubahan toko tersimpan.');
    }

    /**
     * Work in a store's dashboard as if signed in there.
     */
    public function open(Request $request, Store $store): RedirectResponse
    {
        $request->session()->put('platform_store_id', $store->id);
        EventLogger::success('platform.store_opened', ['subject_type' => 'store', 'subject_id' => $store->id]);

        return redirect('/admin');
    }

    public function addAdmin(Request $request, Store $store): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate(['email' => StoreProvisioner::emailRules()], StoreProvisioner::messages());
        $password = $this->provisioner->addAdmin($store, $data['email']);

        EventLogger::success('platform.admin_added', ['subject_type' => 'store', 'subject_id' => $store->id]);

        return back()->with('credentials', $this->credentials($store, $data['email'], $password));
    }

    public function resetPassword(Store $store, int $adminId): RedirectResponse
    {
        $admin = Admin::where('store_id', $store->id)->findOrFail($adminId);
        $password = $this->provisioner->resetPassword($admin);

        EventLogger::success('platform.admin_password_reset', ['subject_type' => 'admin', 'subject_id' => $admin->id]);

        return back()->with('credentials', $this->credentials($store, $admin->email, $password));
    }

    public function removeAdmin(Store $store, int $adminId): RedirectResponse
    {
        $admin = Admin::where('store_id', $store->id)->findOrFail($adminId);
        $admin->delete();

        EventLogger::success('platform.admin_removed', ['subject_type' => 'admin', 'subject_id' => $adminId]);

        return back()->with('success', "Akun {$admin->email} dihapus.");
    }

    public function dismissApplication(StoreApplication $application): RedirectResponse
    {
        $application->update(['status' => 'dismissed']);

        return back()->with('success', "Pengajuan {$application->store_name} ditutup.");
    }

    /**
     * Shown once on the next page; the password is not stored in plain text.
     *
     * @return array<string, ?string>
     */
    private function credentials(Store $store, string $email, string $password, ?string $whatsapp = null): array
    {
        $text = "Halo! Toko {$store->name} sudah siap.\n\nAlamat toko: {$store->url()}\nMasuk pengelola: ".url('/admin/login')
            ."\nEmail: {$email}\nKata sandi: {$password}\n\nSilakan ganti kata sandi setelah masuk, di Pengaturan > Akun.";

        return [
            'email' => $email,
            'password' => $password,
            'text' => $text,
            'whatsapp_url' => $whatsapp ? "https://wa.me/{$whatsapp}?text=".rawurlencode($text) : null,
        ];
    }
}
