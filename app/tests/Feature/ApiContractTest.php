<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApiContractTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Seed a product row the way the admin dashboard does.
     */
    private function seedProduct(array $overrides = []): int
    {
        $categoryId = DB::table('categories')->insertGetId([
            'store_id' => 1,
            'name' => 'Teh',
            'slug' => 'teh',
            'sort_order' => 0,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('products')->insertGetId(array_merge([
            'store_id' => 1,
            'category_id' => $categoryId,
            'prototype_id' => 'proto-'.(DB::table('products')->count() + 1),
            'name' => 'Teh Melati',
            'description' => 'Teh segar.',
            'price' => 12000,
            'options' => '[{"name":"Ukuran","options":[{"label":"Regular","price":0},{"label":"Large","price":3000}]}]',
            'labels' => '["Favorit"]',
            'available' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    public function test_store_config_returns_defaults_when_no_settings_exist(): void
    {
        $this->getJson('/api/store-config')
            ->assertOk()
            ->assertJson([
                'delivery_fee' => 0,
                'store_name' => 'Toko',
                'store_tagline' => '',
                'hero_heading' => 'Pilih favoritmu.',
                'marketing_badges' => [],
                'open_time' => '08:00',
                'close_time' => '21:00',
            ]);
    }

    public function test_store_config_reads_settings_and_splits_badges(): void
    {
        DB::table('store_settings')->insert([
            ['store_id' => 1, 'key' => 'delivery_fee', 'value' => '5000', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'whatsapp', 'value' => '6281234567890', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'store_name', 'value' => 'Kedai Teh', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'marketing_badges', 'value' => "Buka setiap hari\n  Antar area pusat  \n", 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->getJson('/api/store-config')
            ->assertOk()
            ->assertJson([
                'delivery_fee' => 5000,
                'whatsapp' => '6281234567890',
                'store_name' => 'Kedai Teh',
                'marketing_badges' => ['Buka setiap hari', 'Antar area pusat'],
            ]);
    }

    public function test_store_config_exposes_store_address_map_link_and_coordinates(): void
    {
        DB::table('store_settings')->insert([
            ['store_id' => 1, 'key' => 'store_address', 'value' => 'Jl. Melati No. 10, Bandung', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'store_maps_url', 'value' => 'https://maps.google.com/?q=shop', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'store_latitude', 'value' => '-6.9175', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'store_longitude', 'value' => '107.6191', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->getJson('/api/store-config')
            ->assertOk()
            ->assertJson([
                'store_address' => 'Jl. Melati No. 10, Bandung',
                'store_maps_url' => 'https://maps.google.com/?q=shop',
                'store_latitude' => -6.9175,
                'store_longitude' => 107.6191,
            ]);
    }

    public function test_store_config_falls_back_to_environment_whatsapp_when_saved_number_is_blank(): void
    {
        config()->set('store.whatsapp', '6281234567890');
        DB::table('store_settings')->insert(['store_id' => 1,
            'key' => 'whatsapp',
            'value' => '',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/store-config')
            ->assertOk()
            ->assertJson(['whatsapp' => '6281234567890']);
    }

    public function test_products_endpoint_exposes_catalog_fields(): void
    {
        $this->seedProduct();

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment([
                'id' => 'proto-1',
                'name' => 'Teh Melati',
                'desc' => 'Teh segar.',
                'category_name' => 'Teh',
                'image_url' => null,
                'groups' => [[
                    'name' => 'Ukuran',
                    'options' => [
                        ['label' => 'Regular', 'price' => 0],
                        ['label' => 'Large', 'price' => 3000],
                    ],
                ]],
                'labels' => ['Favorit'],
            ]);
    }

    public function test_products_endpoint_returns_view_count_and_view_endpoint_increments_it(): void
    {
        $this->seedProduct();

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonFragment(['view_count' => 0]);

        $this->postJson('/api/products/view', ['product_id' => 'proto-1'])
            ->assertAccepted()
            ->assertJson(['tracked' => true]);

        $this->assertSame(1, (int) DB::table('products')->where('prototype_id', 'proto-1')->value('view_count'));
    }

    public function test_product_view_endpoint_rejects_unknown_product(): void
    {
        $this->postJson('/api/products/view', ['product_id' => 'missing'])
            ->assertNotFound();
    }

    public function test_product_view_is_deduplicated_per_session_per_day(): void
    {
        $this->seedProduct();

        $session = ['X-Session-ID' => 'session-abc'];

        $this->postJson('/api/products/view', ['product_id' => 'proto-1'], $session)
            ->assertAccepted()
            ->assertJson(['tracked' => true, 'counted' => true]);

        // The same visitor refreshing must not count a second time.
        $this->postJson('/api/products/view', ['product_id' => 'proto-1'], $session)
            ->assertAccepted()
            ->assertJson(['tracked' => true, 'counted' => false]);

        $this->assertSame(1, (int) DB::table('product_views')->count());
        $this->assertSame(1, (int) DB::table('products')->where('prototype_id', 'proto-1')->value('view_count'));

        // A different visitor is counted.
        $this->postJson('/api/products/view', ['product_id' => 'proto-1'], ['X-Session-ID' => 'session-xyz'])
            ->assertAccepted()
            ->assertJson(['counted' => true]);

        $this->assertSame(2, (int) DB::table('product_views')->count());
        $this->assertSame(2, (int) DB::table('products')->where('prototype_id', 'proto-1')->value('view_count'));
    }

    public function test_products_endpoint_exposes_period_view_counts(): void
    {
        $productId = $this->seedProduct();

        \App\Models\ProductView::create([
            'product_id' => $productId,
            'session_id' => 'session-a',
            'view_date' => now()->toDateString(),
            'count' => 1,
        ]);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonFragment(['views_7d' => 1, 'views_30d' => 1]);
    }

    public function test_products_endpoint_includes_image_url(): void
    {
        Storage::fake('public');
        $this->seedProduct(['image_path' => 'products/teh.jpg']);
        Storage::disk('public')->put('products/teh.jpg', 'binary');

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonFragment([
                'image_url' => Storage::disk('public')->url('products/teh.jpg'),
            ]);
    }

    public function test_products_endpoint_includes_available_flag(): void
    {
        $this->seedProduct(['available' => true]);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonFragment([
                'available' => 1,
            ]);
    }

    public function test_unavailable_product_is_hidden_from_catalog(): void
    {
        $this->seedProduct(['available' => false]);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_order_creation_returns_code_and_total(): void
    {
        $this->seedProduct();
        DB::table('store_settings')->insert([
            ['store_id' => 1, 'key' => 'delivery_fee', 'value' => '5000', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'whatsapp', 'value' => '6281234567890', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->postJson('/api/orders', [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Antar',
            'address' => 'Jalan Melati 1',
            'items' => [[
                'product_id' => 'proto-1',
                'quantity' => 2,
                'options' => ['Ukuran' => 'Large'],
            ]],
        ])->assertCreated()
            ->assertJson([
                'total' => 35000,
                'whatsapp' => '6281234567890',
            ])
            ->assertJsonStructure(['id', 'code', 'total', 'whatsapp']);

        $this->assertDatabaseHas('orders', [
            'customer_name' => 'Pelanggan',
            'service' => 'Antar',
            'subtotal' => 30000,
            'service_fee' => 5000,
            'total' => 35000,
            'status' => 'pending',
        ]);
    }

    public function test_order_for_pickup_has_no_delivery_fee(): void
    {
        $this->seedProduct();
        DB::table('store_settings')->insert([
            ['store_id' => 1, 'key' => 'delivery_fee', 'value' => '5000', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'whatsapp', 'value' => '6281234567890', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->postJson('/api/orders', [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'items' => [[
                'product_id' => 'proto-1',
                'quantity' => 1,
                'options' => ['Ukuran' => 'Regular'],
            ]],
        ])->assertCreated()->assertJson(['total' => 12000]);

        $this->assertDatabaseHas('orders', ['subtotal' => 12000, 'service_fee' => 0, 'total' => 12000]);
    }

    public function test_order_is_not_saved_when_store_whatsapp_is_not_configured(): void
    {
        config()->set('store.whatsapp', '');
        $this->seedProduct();

        $this->postJson('/api/orders', [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'items' => [[
                'product_id' => 'proto-1',
                'quantity' => 1,
                'options' => ['Ukuran' => 'Regular'],
            ]],
        ])->assertStatus(422)
            ->assertJson([
                'message' => 'Pesanan belum disimpan karena nomor WhatsApp toko belum diatur. Silakan hubungi pengelola toko.',
            ]);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_order_uses_environment_whatsapp_when_saved_number_is_blank(): void
    {
        config()->set('store.whatsapp', '6281234567890');
        $this->seedProduct();
        DB::table('store_settings')->insert(['store_id' => 1,
            'key' => 'whatsapp',
            'value' => '',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/orders', [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'items' => [[
                'product_id' => 'proto-1',
                'quantity' => 1,
                'options' => ['Ukuran' => 'Regular'],
            ]],
        ])->assertCreated()->assertJson(['whatsapp' => '6281234567890']);
    }

    public function test_order_rejects_delivery_without_address(): void
    {
        $this->seedProduct();

        $this->postJson('/api/orders', [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Antar',
            'items' => [['product_id' => 'proto-1', 'quantity' => 1, 'options' => ['Ukuran' => 'Regular']]],
        ])->assertStatus(422)
            ->assertJson(['message' => 'Alamat wajib diisi untuk layanan antar.']);
    }

    public function test_order_rejects_unavailable_product(): void
    {
        $this->seedProduct(['available' => false]);

        $this->postJson('/api/orders', [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'items' => [['product_id' => 'proto-1', 'quantity' => 1, 'options' => ['Ukuran' => 'Regular']]],
        ])->assertStatus(422)
            ->assertJson(['message' => 'Menu tidak tersedia.']);
    }

    public function test_order_rejects_missing_option_choice(): void
    {
        $this->seedProduct();

        $this->postJson('/api/orders', [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'items' => [['product_id' => 'proto-1', 'quantity' => 1, 'options' => []]],
        ])->assertStatus(422)
            ->assertJson(['message' => 'Pilih satu opsi untuk setiap kelompok pilihan.']);
    }

    public function test_order_rejects_unknown_option_label(): void
    {
        $this->seedProduct();

        $this->postJson('/api/orders', [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'items' => [['product_id' => 'proto-1', 'quantity' => 1, 'options' => ['Ukuran' => 'Ekstra Besar']]],
        ])->assertStatus(422)
            ->assertJson(['message' => 'Opsi menu tidak valid.']);
    }

    public function test_order_validation_rejects_invalid_payload(): void
    {
        $this->postJson('/api/orders', [
            'name' => '',
            'phone' => '123',
            'service' => 'Kurir',
            'items' => [],
        ])->assertStatus(422)->assertJsonValidationErrors(['name', 'phone', 'service', 'items']);
    }

    public function test_order_rejects_when_store_is_closed(): void
    {
        $this->seedProduct();
        DB::table('store_settings')->insert([
            ['store_id' => 1, 'key' => 'delivery_fee', 'value' => '5000', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'whatsapp', 'value' => '6281234567890', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'open_time', 'value' => '08:00', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'close_time', 'value' => '21:00', 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Simulate now() = 23:00 (after close_time)
        $this->travelTo(now()->create(2026, 1, 1, 23, 0, 0));

        $this->postJson('/api/orders', [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'items' => [['product_id' => 'proto-1', 'quantity' => 1, 'options' => ['Ukuran' => 'Regular']]],
        ])->assertStatus(422)
            ->assertJson(['message' => 'Toko sedang tutup. Jam buka: 08:00 - 21:00.']);

        $this->travelBack();
    }

    public function test_order_uses_jakarta_time_when_server_timezone_is_utc(): void
    {
        $this->seedProduct();
        DB::table('store_settings')->insert([
            ['store_id' => 1, 'key' => 'delivery_fee', 'value' => '5000', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'whatsapp', 'value' => '6281234567890', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'open_time', 'value' => '08:00', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'close_time', 'value' => '21:00', 'created_at' => now(), 'updated_at' => now()],
        ]);

        // 06:00 UTC is 13:00 in Jakarta; the shop must be open.
        $this->travelTo(now()->setTimezone('UTC')->setDate(2026, 1, 1)->setTime(6, 0));

        $this->postJson('/api/orders', [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'items' => [['product_id' => 'proto-1', 'quantity' => 1, 'options' => ['Ukuran' => 'Regular']]],
        ])->assertCreated();

        $this->travelBack();
    }

    public function test_order_succeeds_when_store_is_open(): void
    {
        $this->seedProduct();
        DB::table('store_settings')->insert([
            ['store_id' => 1, 'key' => 'delivery_fee', 'value' => '5000', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'whatsapp', 'value' => '6281234567890', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'open_time', 'value' => '08:00', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'close_time', 'value' => '21:00', 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Simulate now() = 10:00 (within hours)
        $this->travelTo(now()->create(2026, 1, 1, 10, 0, 0));

        $this->postJson('/api/orders', [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'items' => [['product_id' => 'proto-1', 'quantity' => 1, 'options' => ['Ukuran' => 'Regular']]],
        ])->assertCreated();

        $this->travelBack();
    }

    public function test_order_succeeds_when_operating_hours_are_empty(): void
    {
        $this->seedProduct();
        DB::table('store_settings')->insert([
            ['store_id' => 1, 'key' => 'delivery_fee', 'value' => '5000', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'whatsapp', 'value' => '6281234567890', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->postJson('/api/orders', [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'items' => [['product_id' => 'proto-1', 'quantity' => 1, 'options' => ['Ukuran' => 'Regular']]],
        ])->assertCreated();
    }

    public function test_store_config_reports_open_and_closed_state(): void
    {
        DB::table('store_settings')->insert([
            ['store_id' => 1, 'key' => 'open_time', 'value' => '08:00', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'close_time', 'value' => '21:00', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->travelTo(\Carbon\Carbon::create(2026, 1, 1, 10, 0, 0, 'Asia/Jakarta'));
        $this->getJson('/api/store-config')
            ->assertOk()
            ->assertJson([
                'is_open' => true,
                'status_label' => 'Buka sampai 21:00',
                'status_message' => 'Pesanan diproses selama jam operasional 08:00–21:00.',
            ]);

        // 22:00 in the store timezone is after the 21:00 closing time. The
        // instant is stated in the store timezone so the test does not depend
        // on the server's own timezone.
        $this->travelTo(\Carbon\Carbon::create(2026, 1, 1, 22, 0, 0, 'Asia/Jakarta'));
        $this->getJson('/api/store-config')
            ->assertOk()
            ->assertJson([
                'is_open' => false,
                'status_label' => 'Tutup · Buka besok 08:00',
                'status_message' => 'Toko sedang tutup. Jam buka: 08:00 - 21:00.',
            ]);

        $this->travelBack();
    }

    public function test_checkout_is_idempotent_with_client_token(): void
    {
        $this->seedProduct();
        DB::table('store_settings')->insert([
            ['store_id' => 1, 'key' => 'whatsapp', 'value' => '6281234567890', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'open_time', 'value' => '00:00', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'close_time', 'value' => '23:59', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $payload = [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'client_token' => 'checkout-token-123',
            'items' => [[
                'product_id' => 'proto-1',
                'quantity' => 1,
                'options' => ['Ukuran' => 'Regular'],
            ]],
        ];

        $first = $this->postJson('/api/orders', $payload)->assertCreated()->json();
        $second = $this->postJson('/api/orders', $payload)->assertCreated()->json();

        $this->assertSame($first['code'], $second['code']);
        $this->assertSame($first['id'], $second['id']);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_checkout_stores_per_item_notes(): void
    {
        $this->seedProduct();
        DB::table('store_settings')->insert([
            ['store_id' => 1, 'key' => 'whatsapp', 'value' => '6281234567890', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'open_time', 'value' => '00:00', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'close_time', 'value' => '23:59', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->postJson('/api/orders', [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'items' => [[
                'product_id' => 'proto-1',
                'quantity' => 1,
                'note' => 'Es dipisah',
                'options' => ['Ukuran' => 'Regular'],
            ]],
        ])->assertCreated();

        $items = json_decode(DB::table('orders')->value('items'), true);

        $this->assertSame('Es dipisah', $items[0]['note']);
    }

    public function test_checkout_rate_limits_after_ten_requests(): void
    {
        $this->seedProduct();
        DB::table('store_settings')->insert([
            ['store_id' => 1, 'key' => 'delivery_fee', 'value' => '5000', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'whatsapp', 'value' => '6281234567890', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'open_time', 'value' => '00:00', 'created_at' => now(), 'updated_at' => now()],
            ['store_id' => 1, 'key' => 'close_time', 'value' => '23:59', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $payload = [
            'name' => 'Pelanggan',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'items' => [['product_id' => 'proto-1', 'quantity' => 1, 'options' => ['Ukuran' => 'Regular']]],
        ];

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/orders', $payload)->assertStatus(201);
        }

        $this->postJson('/api/orders', $payload)->assertStatus(429);
    }
}
