<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use App\Support\StoreContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * F-067: per-store public catalog and customer API (/s/{slug}, /api/s/{slug}).
 */
class MultiStoreRoutingTest extends TestCase
{
    use RefreshDatabase;

    private function makeStore(string $name, string $slug, array $overrides = []): Store
    {
        return Store::create(array_merge([
            'name' => $name,
            'slug' => $slug,
            'is_active' => true,
        ], $overrides));
    }

    private function seedSetting(int $storeId, string $key, string $value): void
    {
        DB::table('store_settings')->updateOrInsert(
            ['store_id' => $storeId, 'key' => $key],
            ['value' => $value, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    private function seedProduct(int $storeId, string $name, array $overrides = []): int
    {
        $categoryId = DB::table('categories')->insertGetId([
            'store_id' => $storeId,
            'name' => $name.' kategori',
            'slug' => \Illuminate\Support\Str::slug($name).'-'.$storeId,
            'sort_order' => 1,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('products')->insertGetId(array_merge([
            'store_id' => $storeId,
            'category_id' => $categoryId,
            'prototype_id' => 'proto-'.$storeId.'-'.md5($name),
            'name' => $name,
            'price' => 10000,
            'available' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    private function seedOrder(int $storeId, string $code, array $overrides = []): int
    {
        return DB::table('orders')->insertGetId(array_merge([
            'store_id' => $storeId,
            'code' => $code,
            'customer_name' => 'Pelanggan '.$code,
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'subtotal' => 10000,
            'service_fee' => 0,
            'total' => 10000,
            'status' => 'pending',
            'items' => json_encode([['name' => 'Teh', 'quantity' => 1, 'unit_price' => 10000]]),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    private function twoStores(): array
    {
        $storeA = Store::findOrFail(Store::DEFAULT_ID);
        $storeB = $this->makeStore('Kedai B', 'kedai-b');

        $this->seedSetting($storeA->id, 'store_name', 'Kedai A');
        $this->seedSetting($storeA->id, 'whatsapp', '6281111111111');
        $this->seedSetting($storeA->id, 'delivery_fee', '1000');
        $this->seedSetting($storeA->id, 'open_time', '07:00');
        $this->seedSetting($storeA->id, 'close_time', '20:00');

        $this->seedSetting($storeB->id, 'store_name', 'Kedai B');
        $this->seedSetting($storeB->id, 'whatsapp', '6282222222222');
        $this->seedSetting($storeB->id, 'delivery_fee', '2000');
        $this->seedSetting($storeB->id, 'open_time', '09:00');
        $this->seedSetting($storeB->id, 'close_time', '22:00');

        return [$storeA, $storeB];
    }

    public function test_catalog_page_renders_the_store_named_in_the_url(): void
    {
        [$storeA, $storeB] = $this->twoStores();

        $this->get('/s/'.$storeA->slug)
            ->assertOk()
            ->assertSee('Kedai A')
            ->assertDontSee('Kedai B')
            ->assertSee('data-store-slug="'.$storeA->slug.'"', false);

        $this->get('/s/'.$storeB->slug)
            ->assertOk()
            ->assertSee('Kedai B')
            ->assertDontSee('Kedai A')
            ->assertSee('data-store-slug="'.$storeB->slug.'"', false);
    }

    public function test_unknown_or_inactive_store_returns_404(): void
    {
        $store = $this->makeStore('Tutup', 'tutup', ['is_active' => false]);

        $this->get('/s/tidak-ada')->assertNotFound();
        $this->get('/api/s/tidak-ada/store-config')->assertNotFound();
        $this->get('/s/'.$store->slug)->assertNotFound();
        $this->get('/api/s/'.$store->slug.'/products')->assertNotFound();
    }

    public function test_store_config_endpoint_returns_the_store_settings(): void
    {
        [$storeA, $storeB] = $this->twoStores();

        $this->getJson('/api/s/'.$storeA->slug.'/store-config')
            ->assertOk()
            ->assertJson([
                'store_name' => 'Kedai A',
                'whatsapp' => '6281111111111',
                'delivery_fee' => 1000,
                'store_slug' => $storeA->slug,
            ]);

        $this->getJson('/api/s/'.$storeB->slug.'/store-config')
            ->assertOk()
            ->assertJson([
                'store_name' => 'Kedai B',
                'whatsapp' => '6282222222222',
                'delivery_fee' => 2000,
                'store_slug' => $storeB->slug,
            ]);
    }

    public function test_products_endpoint_only_returns_products_of_the_store(): void
    {
        [$storeA, $storeB] = $this->twoStores();
        $this->seedProduct($storeA->id, 'Produk Hanya A');
        $this->seedProduct($storeB->id, 'Produk Hanya B');

        $this->getJson('/api/s/'.$storeA->slug.'/products')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Produk Hanya A'])
            ->assertJsonMissing(['name' => 'Produk Hanya B']);

        $this->getJson('/api/s/'.$storeB->slug.'/products')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Produk Hanya B'])
            ->assertJsonMissing(['name' => 'Produk Hanya A']);
    }

    public function test_checkout_saves_the_order_in_the_store_from_the_url(): void
    {
        [$storeA, $storeB] = $this->twoStores();
        $this->seedProduct($storeA->id, 'Teh A', ['prototype_id' => 'proto-teh-a']);
        $this->seedProduct($storeB->id, 'Teh B', ['prototype_id' => 'proto-teh-b']);

        $payload = fn (string $prototypeId) => [
            'name' => 'Budi',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'items' => [['product_id' => $prototypeId, 'quantity' => 1]],
        ];

        $this->postJson('/api/s/'.$storeA->slug.'/orders', $payload('proto-teh-a'))->assertCreated();
        $this->postJson('/api/s/'.$storeB->slug.'/orders', $payload('proto-teh-b'))->assertCreated();

        $this->assertDatabaseHas('orders', ['store_id' => $storeA->id]);
        $this->assertDatabaseHas('orders', ['store_id' => $storeB->id]);

        // A product of another store cannot be ordered through this store.
        $this->postJson('/api/s/'.$storeA->slug.'/orders', $payload('proto-teh-b'))
            ->assertStatus(422);
    }

    public function test_product_view_is_tracked_in_the_store_that_owns_the_product(): void
    {
        [$storeA, $storeB] = $this->twoStores();
        $this->seedProduct($storeA->id, 'Teh A', ['prototype_id' => 'proto-teh-a']);
        $this->seedProduct($storeB->id, 'Teh B', ['prototype_id' => 'proto-teh-b']);

        $this->postJson('/api/s/'.$storeA->slug.'/products/view', ['product_id' => 'proto-teh-a'])
            ->assertStatus(202)
            ->assertJson(['tracked' => true]);

        // Store B must not be able to count a view for store A's product.
        $this->postJson('/api/s/'.$storeB->slug.'/products/view', ['product_id' => 'proto-teh-a'])
            ->assertNotFound()
            ->assertJson(['tracked' => false]);
    }

    public function test_order_lookup_only_finds_orders_of_the_store(): void
    {
        [$storeA, $storeB] = $this->twoStores();
        $this->seedOrder($storeA->id, 'ORD-A-1');
        $this->seedOrder($storeB->id, 'ORD-B-1');

        $otp = $this->postJson('/api/s/'.$storeA->slug.'/orders/lookup/otp', ['phone' => '081234567890'])
            ->assertOk()
            ->json('otp_code');

        $this->postJson('/api/s/'.$storeA->slug.'/orders/lookup', [
            'phone' => '081234567890',
            'otp_code' => $otp,
        ])
            ->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.code', 'ORD-A-1');

        // The same OTP cannot be replayed against another store.
        $this->postJson('/api/s/'.$storeB->slug.'/orders/lookup', [
            'phone' => '081234567890',
            'otp_code' => $otp,
        ])->assertStatus(422);
    }

    public function test_track_page_only_finds_orders_of_the_store(): void
    {
        [$storeA, $storeB] = $this->twoStores();

        $token = str_repeat('a', 64);
        $this->seedOrder($storeA->id, 'ORD-A-TRACK', [
            'tracking_token_hash' => hash('sha256', $token),
        ]);

        $this->get('/s/'.$storeA->slug.'/track/'.$token)
            ->assertOk()
            ->assertSee('ORD-A-TRACK');

        $this->get('/s/'.$storeB->slug.'/track/'.$token)
            ->assertOk()
            ->assertSee('Kode Tidak Ditemukan')
            ->assertDontSee('ORD-A-TRACK');

        $this->get('/s/'.$storeA->slug.'/track')
            ->assertOk()
            ->assertSee('Lacak Pesanan');
    }

    public function test_custom_domain_resolves_the_same_store(): void
    {
        [$storeA, $storeB] = $this->twoStores();
        $storeB->update(['domain' => 'kedai-b.example.test']);
        $this->seedProduct($storeB->id, 'Produk Hanya B');

        // The Host header makes ResolveStore match the domain instead of the slug.
        $this->withServerVariables(['HTTP_HOST' => 'kedai-b.example.test'])
            ->getJson('/api/s/'.$storeB->slug.'/store-config')
            ->assertOk()
            ->assertJson(['store_name' => 'Kedai B']);

        $this->withServerVariables(['HTTP_HOST' => 'kedai-b.example.test'])
            ->getJson('/api/s/'.$storeA->slug.'/products')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Produk Hanya B']);
    }

    public function test_legacy_routes_keep_serving_the_default_store(): void
    {
        [$storeA, $storeB] = $this->twoStores();
        $this->seedProduct($storeA->id, 'Produk Hanya A');
        $this->seedProduct($storeB->id, 'Produk Hanya B');

        $this->getJson('/api/store-config')
            ->assertOk()
            ->assertJson(['store_name' => 'Kedai A']);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Produk Hanya A'])
            ->assertJsonMissing(['name' => 'Produk Hanya B']);

        $this->get('/')->assertOk()->assertSee('Kedai A')->assertDontSee('Kedai B');
    }

    public function test_store_context_does_not_leak_between_requests(): void
    {
        [$storeA, $storeB] = $this->twoStores();
        $this->seedProduct($storeA->id, 'Produk Hanya A');
        $this->seedProduct($storeB->id, 'Produk Hanya B');

        $this->getJson('/api/s/'.$storeB->slug.'/products')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Produk Hanya B']);

        $this->assertSame(Store::DEFAULT_ID, StoreContext::id());

        // The next legacy request must be back on the default store.
        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Produk Hanya A'])
            ->assertJsonMissing(['name' => 'Produk Hanya B']);
    }

    public function test_admin_can_create_a_store_with_a_custom_domain(): void
    {
        $admin = Admin::create(['email' => 'owner@example.test', 'password' => 'secret-password']);

        $this->actingAs($admin, 'admin')
            ->post('/admin/stores', ['name' => 'Toko Domain', 'domain' => 'toko-domain.example.test'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('stores', [
            'slug' => 'toko-domain',
            'domain' => 'toko-domain.example.test',
        ]);

        $this->actingAs($admin, 'admin')
            ->post('/admin/stores', ['name' => 'Toko Lain', 'domain' => 'toko-domain.example.test'])
            ->assertSessionHasErrors('domain');

        $this->actingAs($admin, 'admin')
            ->post('/admin/stores', ['name' => 'Toko Salah', 'domain' => 'https://bukan-domain/path'])
            ->assertSessionHasErrors('domain');
    }
}
