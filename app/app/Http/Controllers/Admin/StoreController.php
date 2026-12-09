<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\EventLogger;
use App\Support\ActiveStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Lets one admin own and manage several stores, and switch the active one.
 */
class StoreController extends Controller
{
    /**
     * Default settings copied into every new store so the catalog has sane values.
     *
     * @var array<string, string|null>
     */
    private const DEFAULT_SETTINGS = [
        'whatsapp' => '',
        'delivery_fee' => '0',
        'delivery_fee_per_km' => '0',
        'delivery_included_km' => '0',
        'delivery_rounding_km' => '0.5',
        'delivery_max_km' => '0',
        'store_address' => '',
        'store_maps_url' => '',
        'store_latitude' => '-6.8819220',
        'store_longitude' => '107.5928889',
        'store_name' => '',
        'store_tagline' => '',
        'hero_heading' => 'Pilih minuman favoritmu.',
        'hero_description' => 'Telusuri menu yang tersedia dan sesuaikan racikan sebelum memesan.',
        'marketing_badges' => '',
        'open_time' => '08:00',
        'close_time' => '21:00',
    ];

    public function __construct(private readonly ActiveStore $activeStore) {}

    /**
     * Create a store and make it active for the creator.
     */
    public function store(Request $request)
    {
        $admin = auth('admin')->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'nullable',
                'string',
                'max:60',
                'alpha_dash',
                'lowercase',
                Rule::notIn(config('shop.reserved_slugs', [])),
                Rule::unique('stores', 'slug'),
            ],
            'domain' => [
                'nullable',
                'string',
                'max:190',
                'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/',
                Rule::unique('stores', 'domain'),
            ],
        ], [
            'slug.lowercase' => 'Slug toko harus berupa huruf kecil.',
            'slug.alpha_dash' => 'Slug toko hanya boleh berisi huruf, angka, tanda hubung, dan garis bawah.',
            'slug.not_in' => 'Slug tersebut sudah dipakai halaman lain. Pilih slug lain.',
            'slug.unique' => 'Slug toko sudah digunakan.',
            'domain.regex' => 'Domain harus berbentuk seperti kedai.contoh.com tanpa http:// atau path.',
            'domain.unique' => 'Domain sudah dipakai toko lain.',
        ]);

        $slug = $data['slug'] ?? null;
        $slug = $slug !== null && $slug !== '' ? $slug : $this->uniqueSlug($data['name']);

        $store = DB::transaction(function () use ($data, $slug, $admin) {
            $store = Store::create([
                'name' => $data['name'],
                'slug' => $slug,
                'domain' => $data['domain'] ?? null,
                'owner_admin_id' => $admin?->id,
                'is_active' => true,
            ]);

            if ($admin) {
                $store->admins()->syncWithoutDetaching([$admin->id => ['role' => 'owner']]);
            }

            $this->seedSettings($store, $data['name']);

            return $store;
        });

        $this->activeStore->set($store->id);

        EventLogger::success('store.created', [
            'store_id' => $store->id,
            'slug' => $store->slug,
            'actor' => $admin?->email,
        ]);

        return back()->with('success', "Toko \"{$store->name}\" dibuat dan diaktifkan.");
    }

    /**
     * Switch the dashboard to another store the admin can access.
     */
    public function activate(Request $request, int $id)
    {
        $admin = auth('admin')->user();

        abort_unless($admin && $this->activeStore->canAccess($admin, $id), 403, 'Anda tidak memiliki akses ke toko ini.');

        $store = Store::findOrFail($id);

        $this->activeStore->set($store->id);

        EventLogger::success('store.switched', [
            'store_id' => $store->id,
            'slug' => $store->slug,
            'actor' => $admin->email,
        ]);

        return redirect()->to($this->redirectTarget($request))->with('success', "Toko aktif: {$store->name}.");
    }

    /**
     * Preserve the current dashboard tab when switching stores.
     */
    private function redirectTarget(Request $request): string
    {
        $tab = $request->input('tab');

        return is_string($tab) && $tab !== ''
            ? '/admin?tab='.urlencode($tab)
            : '/admin';
    }

    /**
     * Build a slug that is neither reserved nor already taken.
     */
    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'toko';
        $reserved = config('shop.reserved_slugs', []);
        $slug = $base;
        $suffix = 2;

        while (in_array($slug, $reserved, true) || Store::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function seedSettings(Store $store, string $name): void
    {
        $now = now();

        $rows = [];

        foreach (array_merge(self::DEFAULT_SETTINGS, ['store_name' => $name]) as $key => $value) {
            $rows[] = [
                'store_id' => $store->id,
                'key' => $key,
                'value' => $value,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('store_settings')->insert($rows);
    }
}
