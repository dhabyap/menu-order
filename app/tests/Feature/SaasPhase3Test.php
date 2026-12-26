<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreInvoice;
use App\Services\PlanService;
use App\Support\CurrentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SaasPhase3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentStore::set(null);
    }

    public function test_expired_starter_store_enforces_quotas_and_feature_gating(): void
    {
        $store = Store::create([
            'slug' => 'warung-hemat',
            'name' => 'Warung Hemat',
            'active' => true,
            'plan' => 'starter',
            'trial_ends_at' => now()->subDay(),
        ]);
        $admin = $this->admin($store->id);

        $catId = DB::table('categories')->insertGetId([
            'store_id' => $store->id,
            'name' => 'Minuman',
            'slug' => 'minuman',
        ]);

        for ($i = 1; $i <= 20; $i++) {
            DB::table('products')->insert([
                'store_id' => $store->id,
                'category_id' => $catId,
                'prototype_id' => "p-{$i}",
                'name' => "Menu {$i}",
                'price' => 10000,
                'options' => '[]',
                'labels' => '[]',
                'available' => true,
            ]);
        }

        $this->actingAs($admin, 'admin');

        // 21st product blocked by Starter limit (20).
        $this->post('/admin/products', [
            'name' => 'Menu Ke-21',
            'category' => 'Minuman',
            'price' => 12000,
            'options_json' => '[]',
        ])->assertSessionHasErrors('plan');
        $this->assertSame(20, DB::table('products')->where('store_id', $store->id)->count());

        // CSV export blocked on Starter.
        $this->get('/admin/orders/export')->assertRedirect()->assertSessionHasErrors('plan');

        // Premium theme blocked on Starter, default ceria allowed.
        $this->post('/admin/settings', [
            'store_name' => 'Warung Hemat',
            'delivery_fee' => 0,
            'hero_heading' => 'Halo',
            'hero_description' => 'Menu hemat',
            'theme' => 'butik',
        ])->assertSessionHasErrors('theme');

        $this->post('/admin/settings', [
            'store_name' => 'Warung Hemat',
            'delivery_fee' => 0,
            'hero_heading' => 'Halo',
            'hero_description' => 'Menu hemat',
            'theme' => 'ceria',
        ])->assertSessionHasNoErrors();
    }

    public function test_store_can_checkout_and_upgrade_via_demo_confirmation(): void
    {
        $store = Store::create([
            'slug' => 'kopi-naik-kelas',
            'name' => 'Kopi Naik Kelas',
            'active' => true,
            'plan' => 'starter',
            'trial_ends_at' => now()->subDay(),
        ]);
        $admin = $this->admin($store->id);
        $this->actingAs($admin, 'admin');

        $this->get('/admin')->assertOk()->assertSee('Paket &amp; Tagihan', false);

        $this->post('/admin/billing/checkout', [
            'plan' => 'pro',
            'payment_method' => 'qris',
        ])->assertRedirect('/admin?tab=langganan')->assertSessionHas('success');

        $invoice = StoreInvoice::where('store_id', $store->id)->firstOrFail();
        $this->assertSame('pending', $invoice->status);
        $this->assertSame(49000, $invoice->amount);

        $this->post("/admin/billing/invoices/{$invoice->id}/confirm-demo")
            ->assertRedirect('/admin?tab=langganan')
            ->assertSessionHas('success');

        $this->assertSame('paid', $invoice->fresh()->status);
        $store->refresh();
        $this->assertSame('pro', $store->plan);
        $this->assertTrue($store->subscription_ends_at->isFuture());
        $this->assertSame('pro', app(PlanService::class)->effectivePlan($store));

        // Pro capabilities now unlocked.
        $this->get('/admin/orders/export')->assertOk();
    }

    public function test_billing_webhook_verifies_hmac_signature_and_activates_plan(): void
    {
        $store = Store::create([
            'slug' => 'kedai-webhook',
            'name' => 'Kedai Webhook',
            'active' => true,
            'plan' => 'starter',
            'trial_ends_at' => now()->subDay(),
        ]);

        $invoice = StoreInvoice::create([
            'invoice_number' => 'INV-20261226-ABC123',
            'store_id' => $store->id,
            'plan' => 'bisnis',
            'amount' => 99000,
            'status' => 'pending',
            'payment_method' => 'va_bca',
        ]);

        $payload = json_encode([
            'invoice_number' => $invoice->invoice_number,
            'status' => 'paid',
            'payment_method' => 'va_bca',
            'payment_reference' => 'BCA-998877',
        ]);

        // Bad signature rejected.
        $this->call('POST', '/api/billing/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_BILLING_SIGNATURE' => 'invalid-signature',
        ], $payload)->assertStatus(401);
        $this->assertSame('pending', $invoice->fresh()->status);

        // Valid HMAC signature settles invoice and activates Bisnis plan.
        $sig = hash_hmac('sha256', $payload, (string) config('platform.billing_webhook_secret'));
        $this->call('POST', '/api/billing/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_BILLING_SIGNATURE' => $sig,
        ], $payload)->assertOk()->assertJson([
            'invoice_number' => $invoice->invoice_number,
            'status' => 'paid',
        ]);

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('bisnis', $store->fresh()->plan);
        $this->assertDatabaseHas('store_subscriptions', [
            'store_id' => $store->id,
            'plan' => 'bisnis',
            'status' => 'active',
        ]);
    }

    public function test_platform_shows_mrr_and_can_update_store_plan(): void
    {
        $storeA = Store::create([
            'slug' => 'toko-pro',
            'name' => 'Toko Pro',
            'active' => true,
            'plan' => 'pro',
            'subscription_ends_at' => now()->addDays(20),
        ]);
        Store::create([
            'slug' => 'toko-bisnis',
            'name' => 'Toko Bisnis',
            'active' => true,
            'plan' => 'bisnis',
            'subscription_ends_at' => now()->addDays(20),
        ]);

        $this->actingAs($this->platformAdmin(), 'admin');

        // 49.000 + 99.000 = 148.000
        $this->get('/platform')
            ->assertOk()
            ->assertSee('2 berbayar')
            ->assertSee('Rp148.000');

        $this->put("/platform/stores/{$storeA->id}", [
            'slug' => 'toko-pro',
            'active' => '1',
            'show_on_landing' => '1',
            'plan' => 'bisnis',
        ])->assertSessionHasNoErrors();

        $this->assertSame('bisnis', $storeA->fresh()->plan);
    }
}
