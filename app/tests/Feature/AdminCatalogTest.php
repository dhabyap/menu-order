<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_add_menu_and_configure_store_settings(): void
    {
        $this->actingAs($this->admin(), 'admin');

        $this->post('/admin/products', [
            'name' => 'Teh Melati',
            'category' => 'Teh',
            'price' => 12000,
            'description' => 'Teh segar.',
            'labels' => 'Favorit',
            'options_json' => '[{"name":"Ukuran","options":[{"label":"Regular","price":0},{"label":"Large","price":3000}]}]',
        ])->assertRedirect();

        $product = DB::table('products')->first();
        $this->assertSame('Teh Melati', $product->name);
        $this->assertNotEmpty($product->prototype_id);
        $this->get('/admin')
            ->assertOk()
            ->assertSee('Teh Melati')
            ->assertSee('action-stock', false)
            ->assertSee('Edit Teh Melati')
            ->assertSee('Tambah Menu Baru')
            ->assertSee('add-option-group', false)
            ->assertSee('id="options-json"', false);

        $this->post('/admin/settings', [
            'whatsapp' => '6281234567890',
            'delivery_fee' => 5000,
            'delivery_fee_per_km' => 2000,
            'delivery_included_km' => 1,
            'delivery_rounding_km' => 0.5,
            'delivery_max_km' => 20,
            'store_address' => 'Jalan Toko 1, Jakarta',
            'store_latitude' => -6.2,
            'store_longitude' => 106.8,
            'store_name' => 'Kedai Teh',
            'store_tagline' => 'Teh harian',
            'hero_heading' => 'Menu teh kami',
            'hero_description' => 'Pilih racikan favorit.',
            'marketing_badges' => "Buka setiap hari\nAntar area pusat",
        ])->assertRedirect();

        $this->getJson('/api/store-config')
            ->assertOk()
            ->assertJson([
                'whatsapp' => '6281234567890',
                'delivery_fee' => 5000,
                'store_name' => 'Kedai Teh',
                'marketing_badges' => ['Buka setiap hari', 'Antar area pusat'],
            ]);
        $this->getJson('/api/products')->assertOk()->assertJsonFragment(['name' => 'Teh Melati']);

        $this->put('/admin/products/'.$product->id, [
            'name' => 'Teh Melati Large',
            'category' => 'Teh',
            'price' => 14000,
            'description' => 'Porsi besar.',
            'labels' => 'Favorit, Baru',
            'options_json' => '[]',
        ])->assertRedirect();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Teh Melati Large', 'price' => 14000]);

        $this->patch('/admin/products/'.$product->id)
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertDatabaseHas('products', ['id' => $product->id, 'available' => false]);
        $this->delete('/admin/products/'.$product->id)
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_admin_can_upload_and_remove_store_logo(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD extension is not installed.');
        }
        Storage::fake('public');
        $this->actingAs($this->admin(), 'admin');
        $settings = [
            'whatsapp' => '',
            'delivery_fee' => 0,
            'store_name' => 'Kedai Contoh',
            'store_tagline' => 'Teh segar',
            'hero_heading' => 'Menu',
            'hero_description' => 'Deskripsi',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ];

        $this->post('/admin/settings', $settings)->assertRedirect();
        $path = DB::table('store_settings')->where('key', 'logo_path')->value('value');
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);
        $this->getJson('/api/store-config')->assertJsonPath('logo_url', Storage::disk('public')->url($path));
        $this->get('/admin')->assertSee('img class="mark brand-logo"', false);

        $this->post('/admin/settings', array_merge($settings, ['logo' => null, 'remove_logo' => '1']))->assertRedirect();
        $this->assertDatabaseMissing('store_settings', ['key' => 'logo_path']);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_order_total_uses_menu_option_price_and_saved_delivery_fee(): void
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
        DB::table('products')->insert([
            'store_id' => 1,
            'category_id' => $categoryId,
            'prototype_id' => 'test-tea',
            'name' => 'Teh Melati',
            'description' => '',
            'price' => 12000,
            'options' => '[{"name":"Ukuran","options":[{"label":"Large","price":3000}]}]',
            'labels' => '[]',
            'available' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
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
                'product_id' => 'test-tea',
                'quantity' => 2,
                'options' => ['Ukuran' => 'Large'],
            ]],
        ])->assertCreated()->assertJson(['total' => 35000]);

        $this->assertDatabaseHas('orders', ['subtotal' => 30000, 'service_fee' => 5000, 'total' => 35000]);
    }

    public function test_admin_can_upload_and_remove_a_product_image(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD extension is not installed.');
        }
        Storage::fake('public');
        $this->actingAs($this->admin(), 'admin');

        $this->post('/admin/products', [
            'name' => 'Teh Foto',
            'category' => 'Teh',
            'price' => 12000,
            'options_json' => '[]',
            'image' => UploadedFile::fake()->image('teh.jpg'),
        ])->assertRedirect();

        $product = DB::table('products')->where('name', 'Teh Foto')->first();
        $this->assertNotNull($product->image_path);
        Storage::disk('public')->assertExists($product->image_path);

        // Stored image should be WebP and under 500 KB
        $stored = Storage::disk('public')->get($product->image_path);
        $this->assertNotEmpty($stored);
        $this->assertLessThan(512000, strlen($stored));
        $this->assertSame('webp', pathinfo($product->image_path, PATHINFO_EXTENSION));

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonFragment(['image_url' => Storage::disk('public')->url($product->image_path)]);

        $this->put('/admin/products/'.$product->id, [
            'name' => 'Teh Foto',
            'category' => 'Teh',
            'price' => 12000,
            'options_json' => '[]',
            'remove_image' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'image_path' => null]);
        Storage::disk('public')->assertMissing($product->image_path);
    }
}
