<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use App\Support\CurrentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SaasPhase4Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentStore::set(null);
    }

    public function test_owner_can_manage_team_members_within_plan_quota(): void
    {
        $starterStore = Store::create([
            'slug' => 'starter-tim',
            'name' => 'Starter Tim',
            'active' => true,
            'plan' => 'starter',
            'trial_ends_at' => now()->subDay(),
        ]);
        $starterOwner = Admin::create([
            'store_id' => $starterStore->id,
            'role' => Admin::ROLE_OWNER,
            'email' => 'starter-owner@example.test',
            'password' => 'secret-1234',
        ]);

        // Starter plan allows only 1 admin.
        $this->actingAs($starterOwner, 'admin');
        $this->post('/admin/team', [
            'email' => 'kasir1@example.test',
            'role' => 'cashier',
        ])->assertSessionHasErrors('team', null, 'team');
        $this->assertDatabaseMissing('admins', ['email' => 'kasir1@example.test']);

        // Pro plan allows up to 3 admins.
        $starterStore->update(['plan' => 'pro', 'subscription_ends_at' => now()->addDays(30)]);

        $this->post('/admin/team', [
            'email' => 'Kasir1@Example.test',
            'role' => 'cashier',
        ])->assertRedirect('/admin?tab=pengaturan#tim')->assertSessionHas('team_credentials');

        $cashier = Admin::where('email', 'kasir1@example.test')->firstOrFail();
        $this->assertSame(Admin::ROLE_CASHIER, $cashier->role);

        // Cannot delete self or last owner; can delete added cashier.
        $this->delete("/admin/team/{$starterOwner->id}")->assertSessionHasErrors('team', null, 'team');
        $this->delete("/admin/team/{$cashier->id}")->assertRedirect('/admin?tab=pengaturan#tim');
        $this->assertDatabaseMissing('admins', ['id' => $cashier->id]);
    }

    public function test_cashier_can_process_orders_and_toggle_stock_but_is_blocked_from_owner_routes(): void
    {
        $store = Store::create([
            'slug' => 'kedai-kasir',
            'name' => 'Kedai Kasir',
            'active' => true,
            'plan' => 'pro',
            'subscription_ends_at' => now()->addDays(30),
        ]);
        $cashier = Admin::create([
            'store_id' => $store->id,
            'role' => Admin::ROLE_CASHIER,
            'email' => 'kasir@example.test',
            'password' => 'secret-1234',
        ]);

        $catId = DB::table('categories')->insertGetId(['store_id' => $store->id, 'name' => 'Kopi', 'slug' => 'kopi']);
        $productId = DB::table('products')->insertGetId([
            'store_id' => $store->id,
            'category_id' => $catId,
            'prototype_id' => 'kopi-1',
            'name' => 'Kopi Hitam',
            'price' => 12000,
            'options' => '[]',
            'labels' => '[]',
            'available' => true,
        ]);
        $orderId = DB::table('orders')->insertGetId([
            'store_id' => $store->id,
            'code' => 'ORD-KASIR-1',
            'customer_name' => 'Sari',
            'phone' => '081234567890',
            'service' => 'Ambil Sendiri',
            'subtotal' => 12000,
            'service_fee' => 0,
            'total' => 12000,
            'status' => 'pending',
            'items' => '[]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($cashier, 'admin');

        // Dashboard renders without owner-only tabs/buttons.
        $this->get('/admin')
            ->assertOk()
            ->assertDontSee('data-tab="kategori"', false)
            ->assertDontSee('data-tab="langganan"', false)
            ->assertDontSee('id="open-add-menu"', false);

        // Allowed for cashier: order status & toggle stock.
        $this->patchJson("/admin/orders/{$orderId}/status", ['status' => 'processing'])->assertOk();
        $this->patch("/admin/products/{$productId}")->assertRedirect();
        $this->assertFalse((bool) DB::table('products')->where('id', $productId)->value('available'));

        // Forbidden for cashier.
        $this->post('/admin/settings', ['store_name' => 'Ubah', 'delivery_fee' => 0, 'hero_heading' => 'A', 'hero_description' => 'B'])->assertForbidden();
        $this->post('/admin/products', ['name' => 'X', 'category' => 'Kopi', 'price' => 1000, 'options_json' => '[]'])->assertForbidden();
        $this->delete("/admin/products/{$productId}")->assertForbidden();
        $this->get('/admin/orders/export')->assertForbidden();
        $this->post('/admin/billing/checkout', ['plan' => 'bisnis'])->assertForbidden();
        $this->post('/admin/team', ['email' => 'x@example.test', 'role' => 'cashier'])->assertForbidden();
    }

    public function test_whatsapp_otp_gateway_sends_http_request_when_configured(): void
    {
        config()->set('store.order_lookup', true);
        config()->set('services.whatsapp_otp.endpoint', 'https://wa-gateway.example.test/send');
        config()->set('services.whatsapp_otp.token', 'secret-wa-token');

        Http::fake([
            'https://wa-gateway.example.test/*' => Http::response(['sent' => true], 200),
        ]);

        $this->postJson('/toko/api/orders/lookup/otp', ['phone' => '081234567890'])
            ->assertOk()
            ->assertJsonFragment(['message' => 'Kode OTP telah dikirim ke WhatsApp Anda']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://wa-gateway.example.test/send'
                && $request->hasHeader('Authorization', 'Bearer secret-wa-token')
                && $request['phone'] === '6281234567890'
                && ! empty($request['code']);
        });
    }

    public function test_custom_domain_and_subdomain_resolve_store_and_require_bisnis_plan(): void
    {
        $proStore = Store::create([
            'slug' => 'toko-pro-domain',
            'name' => 'Toko Pro Domain',
            'active' => true,
            'plan' => 'pro',
            'subscription_ends_at' => now()->addDays(20),
        ]);
        $proOwner = Admin::create([
            'store_id' => $proStore->id,
            'role' => Admin::ROLE_OWNER,
            'email' => 'pro-domain@example.test',
            'password' => 'secret-1234',
        ]);

        $this->actingAs($proOwner, 'admin');
        $this->post('/admin/settings', [
            'store_name' => 'Toko Pro Domain',
            'delivery_fee' => 0,
            'hero_heading' => 'Halo',
            'hero_description' => 'Desc',
            'custom_domain' => 'order.tokokeren.com',
        ])->assertSessionHasErrors('custom_domain');

        // Upgrade to Bisnis unlocks custom_domain.
        $proStore->update(['plan' => 'bisnis']);
        $this->post('/admin/settings', [
            'store_name' => 'Toko Pro Domain',
            'delivery_fee' => 0,
            'hero_heading' => 'Halo',
            'hero_description' => 'Desc',
            'custom_domain' => 'https://order.tokokeren.com/',
        ])->assertSessionHasNoErrors();

        $this->assertSame('order.tokokeren.com', $proStore->fresh()->custom_domain);

        $catId = DB::table('categories')->insertGetId(['store_id' => $proStore->id, 'name' => 'Barang', 'slug' => 'barang']);
        DB::table('products')->insert([
            'store_id' => $proStore->id,
            'category_id' => $catId,
            'prototype_id' => 'barang-1',
            'name' => 'Produk Custom Domain',
            'price' => 50000,
            'options' => '[]',
            'labels' => '[]',
            'available' => true,
        ]);

        // Visiting custom domain root resolves the store catalog and API.
        $this->get('http://order.tokokeren.com/')
            ->assertOk()
            ->assertSee('Toko Pro Domain');
        $this->getJson('http://order.tokokeren.com/api/products')
            ->assertOk()
            ->assertJsonPath('0.name', 'Produk Custom Domain');

        // Visiting subdomain when platform.domain is configured resolves by slug.
        config()->set('platform.domain', 'warunglink.test');
        $this->get('http://toko-pro-domain.warunglink.test/')
            ->assertOk()
            ->assertSee('Toko Pro Domain');
    }
}
