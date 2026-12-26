<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Store;
use App\Models\StoreApplication;
use App\Services\EventLogger;
use App\Services\PlanService;
use App\Services\StoreProvisioner;
use App\Support\OrderStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The platform admin's view over all stores.
 */
class StoreController extends Controller
{
    public function __construct(
        private readonly StoreProvisioner $provisioner,
        private readonly PlanService $plans,
    ) {}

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

        $planPrices = collect($this->plans->all())->pluck('price', 'id')->all();
        $paidStores = Store::where('active', true)
            ->whereIn('plan', ['pro', 'bisnis'])
            ->where(fn ($q) => $q->whereNull('subscription_ends_at')->orWhere('subscription_ends_at', '>', now()))
            ->get(['id', 'plan']);
        $platformMrr = $paidStores->sum(fn (Store $s) => (int) ($planPrices[$s->plan] ?? 0));

        $application = StoreApplication::where('status', 'new')->find($request->integer('pengajuan'));

        return view('platform.index', [
            'stores' => $stores,
            'activeStoreCount' => Store::where('active', true)->count(),
            'paidStoreCount' => $paidStores->count(),
            'platformMrr' => $platformMrr,
            'recentOrdersTotal' => DB::table('orders')->where('created_at', '>=', $since)->count(),
            'orders' => $orders,
            'products' => $products,
            'withoutWhatsApp' => $withoutWhatsApp,
            'planLabels' => $stores->getCollection()->mapWithKeys(fn (Store $s) => [$s->id => $this->plans->statusLabel($s)])->all(),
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
            'plans' => $this->plans->all(),
            'planLabel' => $this->plans->statusLabel($store),
        ]);
    }

    public function update(Request $request, Store $store): RedirectResponse
    {
        $planIds = collect($this->plans->all())->pluck('id')->all();
        $rawDomain = $request->input('custom_domain');
        if (is_string($rawDomain)) {
            $cleanDomain = rtrim((string) preg_replace('#^https?://#', '', strtolower(trim($rawDomain))), '/');
            $request->merge(['custom_domain' => $cleanDomain === '' ? null : $cleanDomain]);
        }

        $data = $request->validate([
            'slug' => StoreProvisioner::slugRules($store),
            'plan' => ['nullable', Rule::in($planIds)],
            'custom_domain' => [
                'nullable',
                'string',
                'max:120',
                'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i',
                Rule::unique('stores', 'custom_domain')->ignore($store->id),
            ],
        ], StoreProvisioner::messages());

        $updates = [
            'slug' => $data['slug'],
            'active' => $request->boolean('active'),
            'show_on_landing' => $request->boolean('show_on_landing'),
        ];

        if (array_key_exists('custom_domain', $data)) {
            $updates['custom_domain'] = $data['custom_domain'];
        }

        if (! empty($data['plan'])) {
            $updates['plan'] = $data['plan'];
            if ($data['plan'] === 'starter') {
                $updates['subscription_ends_at'] = null;
            } elseif ($store->plan !== $data['plan'] || ! $store->subscription_ends_at || $store->subscription_ends_at->isPast()) {
                $updates['subscription_ends_at'] = now()->addDays(30);
                $updates['trial_ends_at'] = null;
            }
        }

        $store->update($updates);

        EventLogger::success('platform.store_updated', [
            'subject_type' => 'store',
            'subject_id' => $store->id,
            'slug' => $store->slug,
            'active' => $store->active,
            'show_on_landing' => $store->show_on_landing,
            'plan' => $store->plan,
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
