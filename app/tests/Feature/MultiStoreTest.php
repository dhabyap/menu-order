<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use App\Services\DeliveryQuoteService;
use App\Support\CurrentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class MultiStoreTest extends TestCase
{
    use RefreshDatabase;

    private Store $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->other = Store::create(['slug' => 'kopi-senja', 'name' => 'Kopi Senja', 'active' => true]);

        foreach ([1 => ['Toko Satu', '6281111111111'], $this->other->id => ['Kopi Senja', '6282222222222']] as $id => [$name, $wa]) {
            DB::table('store_settings')->insert([
                ['store_id' => $id, 'key' => 'store_name', 'value' => $name],
                ['store_id' => $id, 'key' => 'whatsapp', 'value' => $wa],
            ]);
            $category = DB::table('categories')->insertGetId(['store_id' => $id, 'name' => 'Minuman', 'slug' => 'minuman']);
            DB::table('products')->insert([
                'store_id' => $id, 'category_id' => $category, 'prototype_id' => "produk-{$id}",
                'name' => "Menu {$name}", 'price' => 10000, 'options' => '[]', 'labels' => '[]', 'available' => true,
            ]);
        }

        // Requests must find their store themselves.
        CurrentStore::set(null);
    }

    private function order(string $prefix, string $productId, string $token = 'token-a'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson("{$prefix}/api/orders", [
            'name' => 'Budi', 'phone' => '081234567890', 'service' => 'Ambil Sendiri', 'client_token' => $token,
            'items' => [['product_id' => $productId, 'quantity' => 1, 'options' => []]],
        ]);
    }

    public function test_each_address_shows_its_own_store(): void
    {
        $this->get('/toko')->assertOk()->assertSee('Toko Satu')->assertDontSee('Kopi Senja');
        $this->get('/kopi-senja')->assertOk()->assertSee('Kopi Senja')->assertDontSee('Toko Satu');
        $this->get('/tidak-ada')->assertNotFound();

        $this->getJson('/toko/api/products')->assertJsonCount(1)->assertJsonPath('0.name', 'Menu Toko Satu');
        $this->getJson('/kopi-senja/api/products')->assertJsonCount(1)->assertJsonPath('0.name', 'Menu Kopi Senja');
        $this->getJson('/kopi-senja/api/store-config')->assertJsonPath('whatsapp', '6282222222222');
    }

    public function test_inactive_store_is_closed_everywhere(): void
    {
        $admin = $this->admin($this->other->id);
        $this->other->update(['active' => false]);

        $this->get('/kopi-senja')->assertNotFound();
        $this->getJson('/kopi-senja/api/products')->assertNotFound();
        $this->actingAs($admin, 'admin')->get('/admin')->assertForbidden();
    }

    public function test_order_goes_to_the_store_it_was_placed_in(): void
    {
        $this->order('/kopi-senja', 'produk-1')->assertStatus(422);

        $response = $this->order('/kopi-senja', "produk-{$this->other->id}")->assertSuccessful();
        $this->assertStringContainsString('wa.me/6282222222222', $response->json('whatsapp_url'));
        $this->assertStringContainsString('/kopi-senja/track/', $response->json('tracking_url'));
        $this->assertSame([$this->other->id], DB::table('orders')->pluck('store_id')->map(fn ($id) => (int) $id)->all());

        $token = $response->json('tracking_token');
        $this->get("/kopi-senja/track/{$token}")->assertOk()->assertSee($response->json('code'));
        $this->get("/toko/track/{$token}")->assertOk()->assertDontSee($response->json('code'));
        $this->get("/toko/checkout/success/{$token}")->assertNotFound();
    }

    public function test_old_addresses_lead_to_the_right_store(): void
    {
        $token = $this->order('/kopi-senja', "produk-{$this->other->id}")->json('tracking_token');

        $this->get('/track')->assertRedirect(url('/toko/track'));
        $this->get("/track/{$token}")->assertRedirect(url("/kopi-senja/track/{$token}"));
        $this->get("/checkout/success/{$token}")->assertRedirect(url("/kopi-senja/checkout/success/{$token}"));
        $this->getJson('/api/products')->assertJsonPath('0.name', 'Menu Toko Satu');
    }

    public function test_env_whatsapp_is_never_used_for_another_store(): void
    {
        config(['store.whatsapp' => '6289999999999']);
        DB::table('store_settings')->where('key', 'whatsapp')->update(['value' => '']);

        $this->getJson('/toko/api/store-config')->assertJsonPath('whatsapp', '6289999999999');
        $this->getJson('/kopi-senja/api/store-config')->assertJsonPath('whatsapp', '');
        $this->order('/kopi-senja', "produk-{$this->other->id}")->assertStatus(422);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_delivery_quote_is_only_valid_in_its_own_store(): void
    {
        $quotes = app(DeliveryQuoteService::class);
        foreach ([1, $this->other->id] as $id) {
            DB::table('store_settings')->insert([
                ['store_id' => $id, 'key' => 'store_latitude', 'value' => '-6.2'],
                ['store_id' => $id, 'key' => 'store_longitude', 'value' => '106.8'],
            ]);
        }
        Http::fake(['*' => Http::response([])]);
        CurrentStore::set(Store::find(1));
        $quote = $quotes->quote('Jalan Contoh 1', true);
        $this->assertIsArray($quotes->validateQuote($quote['quote_id'], 'Jalan Contoh 1'));

        CurrentStore::set($this->other);
        $this->expectException(RuntimeException::class);
        $quotes->validateQuote($quote['quote_id'], 'Jalan Contoh 1');
    }

    public function test_admin_sees_and_changes_only_their_store(): void
    {
        $this->order('/toko', 'produk-1')->assertSuccessful();
        $orderId = DB::table('orders')->value('id');
        $code = DB::table('orders')->value('code');
        $productId = DB::table('products')->where('store_id', 1)->value('id');
        $categoryId = DB::table('categories')->where('store_id', 1)->value('id');
        $before = [DB::table('products')->find($productId), DB::table('categories')->find($categoryId), DB::table('orders')->find($orderId)];

        $this->actingAs($this->admin($this->other->id), 'admin');

        $this->get('/admin')->assertOk()->assertSee('Menu Kopi Senja')->assertDontSee('Menu Toko Satu')->assertDontSee($code);
        $this->getJson('/admin/orders')->assertJsonPath('count', 0)->assertDontSee($code);
        $this->get('/admin/orders/table')->assertDontSee($code);
        $this->assertStringNotContainsString($code, $this->get('/admin/orders/export')->streamedContent());
        $this->getJson("/admin/orders/{$orderId}")->assertNotFound();
        $this->patchJson("/admin/orders/{$orderId}/status", ['status' => 'processing'])->assertNotFound();

        $this->put("/admin/products/{$productId}", ['name' => 'X', 'category' => 'X', 'price' => 1, 'options_json' => '[]'])->assertNotFound();
        $this->patch("/admin/products/{$productId}")->assertNotFound();
        $this->delete("/admin/products/{$productId}")->assertNotFound();
        $this->patchJson('/admin/products/reorder', ['order' => [$productId]])->assertStatus(422);

        $this->putJson("/admin/categories/{$categoryId}", ['name' => 'X'])->assertNotFound();
        $this->deleteJson("/admin/categories/{$categoryId}")->assertNotFound();
        $this->patchJson('/admin/categories/reorder', ['order' => [$categoryId]])->assertStatus(422);
        $this->postJson('/admin/categories/merge', ['ids' => [$categoryId, $categoryId], 'target_id' => $categoryId])->assertStatus(422);

        $this->assertEquals($before, [DB::table('products')->find($productId), DB::table('categories')->find($categoryId), DB::table('orders')->find($orderId)]);
    }

    public function test_admin_writes_land_in_their_own_store(): void
    {
        $this->actingAs($this->admin($this->other->id), 'admin');

        $this->post('/admin/products', ['name' => 'Kopi Baru', 'category' => 'Minuman', 'price' => 9000, 'options_json' => '[]'])->assertSessionHasNoErrors();
        $product = DB::table('products')->where('name', 'Kopi Baru')->first();
        $this->assertSame($this->other->id, (int) $product->store_id);
        $this->assertSame($this->other->id, (int) DB::table('categories')->where('id', $product->category_id)->value('store_id'));

        $this->postJson('/admin/categories', ['name' => 'Makanan'])->assertCreated();
        $this->postJson('/admin/categories', ['name' => 'Makanan'])->assertStatus(422);
        $this->actingAs($this->admin(1, 'satu@example.test'), 'admin')->postJson('/admin/categories', ['name' => 'Makanan'])->assertCreated();

        $this->actingAs($this->admin($this->other->id), 'admin')->post('/admin/settings', [
            'store_name' => 'Kopi Senja Baru', 'delivery_fee' => 0, 'hero_heading' => 'Halo', 'hero_description' => 'Hai', 'theme' => 'malam',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Toko Satu', DB::table('store_settings')->where('store_id', 1)->where('key', 'store_name')->value('value'));
        $this->get('/kopi-senja')->assertSee('data-theme="malam"', false);
        $this->get('/toko')->assertSee('data-theme="ceria"', false);
    }

    public function test_logs_and_backups_do_not_cross_stores(): void
    {
        $this->actingAs($this->admin(1, 'operator@example.test'), 'admin')->postJson('/admin/categories', ['name' => 'Rahasia'])->assertCreated();

        $this->actingAs($this->admin($this->other->id), 'admin');
        $this->getJson('/admin/activity-log')->assertJsonCount(0, 'logs');
        $this->assertStringNotContainsString('operator@', $this->getJson('/admin/system-log')->getContent());
        $this->postJson('/platform/system/backups')->assertForbidden();
        $this->get('/platform/system/backups/x.sql')->assertForbidden();
    }

    public function test_command_creates_a_working_store_account(): void
    {
        $this->artisan('store:create', ['slug' => 'admin', 'name' => 'X', 'email' => 'x@example.test'])->assertFailed();
        $this->artisan('store:create', ['slug' => 'Roti Enak', 'name' => 'X', 'email' => 'x@example.test'])->assertFailed();
        $this->artisan('store:create', ['slug' => 'kopi-senja', 'name' => 'X', 'email' => 'x@example.test'])->assertFailed();
        $this->assertDatabaseCount('stores', 2);

        $this->withoutMockingConsoleOutput();
        Artisan::call('store:create', ['slug' => 'roti-enak', 'name' => 'Roti Enak', 'email' => 'Roti@Example.test', '--whatsapp' => '6283333333333']);
        preg_match('/Password\s+: (\S+)/', Artisan::output(), $match);
        $admin = Admin::where('email', 'roti@example.test')->firstOrFail();
        $this->assertTrue(Hash::check($match[1], $admin->password));
        CurrentStore::set(null);

        $this->get('/roti-enak')->assertOk()->assertSee('Roti Enak');
        $this->post('/admin/login', ['email' => 'roti@example.test', 'password' => $match[1]])->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertSee('Roti Enak')->assertDontSee('Menu Toko Satu');
    }

    public function test_store_data_is_unreachable_without_a_store(): void
    {
        $this->expectException(LogicException::class);
        CurrentStore::table('orders');
    }

    public function test_shop_pages_link_to_the_dashboard_for_their_own_managers_only(): void
    {
        $other = \App\Models\Store::create(['slug' => 'toko-lain', 'name' => 'Toko Lain']);
        $pages = ['/toko', '/toko/track'];

        foreach ($pages as $page) {
            $this->get($page)->assertOk()->assertDontSee('admin-bar', false);
        }

        $this->actingAs($this->admin(), 'admin');
        foreach ($pages as $page) {
            $this->get($page)->assertSee('href="'.url('/admin').'"', false);
        }

        $this->actingAs($this->admin($other->id, 'lain@example.test'), 'admin');
        $this->get('/toko')->assertOk()->assertDontSee('admin-bar', false);

        $this->actingAs($this->platformAdmin(), 'admin');
        $this->get('/toko')->assertSee('href="'.url('/platform/stores/1').'"', false);
    }
}
