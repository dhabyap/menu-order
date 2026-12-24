<?php

namespace Database\Seeders;

use App\Models\Store;
use App\Support\CurrentStore;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Copies the public catalogue of a live store into the local database, so
 * design work happens with real products and photos. Only reads the public
 * API; no orders or customer data are involved.
 *
 * DEMO_SOURCE_URL=https://menu.abysoft.my.id php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('DemoSeeder hanya untuk environment local.');
        }

        if (DB::table('products')->exists()) {
            $this->command?->warn('Produk sudah ada, DemoSeeder dilewati.');

            return;
        }

        $source = rtrim((string) env('DEMO_SOURCE_URL', 'https://menu.abysoft.my.id'), '/');
        $config = Http::acceptJson()->timeout(30)->get("{$source}/api/store-config")->throw()->json();
        $products = Http::acceptJson()->timeout(30)->get("{$source}/api/products")->throw()->json();
        $stamps = ['created_at' => now(), 'updated_at' => now()];

        $settings = collect($config)->only([
            'store_name', 'store_tagline', 'hero_heading', 'hero_description', 'store_address',
            'store_maps_url', 'store_latitude', 'store_longitude', 'open_time', 'close_time',
            'delivery_fee', 'delivery_fee_per_km', 'delivery_included_km', 'delivery_rounding_km', 'delivery_max_km',
        ])->merge([
            'marketing_badges' => implode("\n", $config['marketing_badges'] ?? []),
            'logo_path' => $this->copyImage($config['logo_url'] ?? null),
            'brand_color' => '#3b1b14',
            'accent_color' => '#fbb731',
            // Deliberately unreachable: local tests must never message the real store.
            'whatsapp' => '6280000000000',
        ]);

        $store = Store::default() ?? throw new RuntimeException('Jalankan migrasi dulu: belum ada toko.');
        $store->update(['name' => $settings['store_name'], 'slug' => Str::slug($settings['store_name'])]);
        CurrentStore::set($store);

        foreach ($settings as $key => $value) {
            CurrentStore::putSetting($key, $value);
        }

        $categoryIds = [];
        $items = [];

        foreach ($products as $i => $product) {
            $category = $product['category_name'] ?? 'Lainnya';
            $categoryIds[$category] ??= DB::table('categories')->insertGetId([
                'store_id' => $store->id,
                'name' => $category,
                'slug' => Str::slug($category),
                'sort_order' => count($categoryIds) + 1,
            ] + $stamps);

            $id = DB::table('products')->insertGetId([
                'store_id' => $store->id,
                'category_id' => $categoryIds[$category],
                'prototype_id' => $product['prototype_id'],
                'name' => $product['name'],
                'description' => $product['description'],
                'price' => $product['price'],
                'tone' => $product['tone'],
                'icon' => $product['icon'],
                'image_path' => $this->copyImage($product['image_url'] ?? null),
                'labels' => json_encode($product['labels'] ?? []),
                'options' => json_encode($product['groups'] ?? []),
                'available' => true,
                'is_recommended' => $product['is_recommended'],
                'sort_order' => $i + 1,
            ] + $stamps);

            if (($sold = (int) ($product['sold_quantity'] ?? 0)) > 0) {
                $items[] = [
                    'product_id' => $id,
                    'name' => $product['name'],
                    'quantity' => $sold,
                    'unit_price' => $product['price'],
                    'subtotal' => $product['price'] * $sold,
                    'options' => [],
                    'note' => null,
                ];
            }
        }

        // One made-up finished order reproduces the best-seller ranking.
        $total = array_sum(array_column($items, 'subtotal'));
        DB::table('orders')->insert([
            'store_id' => $store->id,
            'code' => 'DEMO-0001',
            'customer_name' => 'Pelanggan Contoh',
            'phone' => '080000000000',
            'service' => 'Ambil Sendiri',
            'subtotal' => $total,
            'service_fee' => 0,
            'total' => $total,
            'status' => 'completed',
            'items' => json_encode($items),
        ] + $stamps);
    }

    private function copyImage(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        $path = 'products/'.basename((string) parse_url($url, PHP_URL_PATH));
        if (! Storage::disk('public')->exists($path)) {
            Storage::disk('public')->put($path, Http::timeout(60)->retry(4, 1500)->get($url)->throw()->body());
        }

        return $path;
    }
}
