<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreInvoice;
use App\Support\CurrentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProductionIntegrationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentStore::set(null);
    }

    public function test_midtrans_checkout_creates_invoice_with_redirect_url_and_handles_failure(): void
    {
        config()->set('services.billing.gateway', 'midtrans');
        config()->set('services.billing.sandbox', true);
        config()->set('services.billing.midtrans.server_key', 'SB-Mid-server-test123');
        config()->set('services.billing.midtrans.client_key', 'SB-Mid-client-test123');

        $store = Store::create([
            'slug' => 'warung-midtrans',
            'name' => 'Warung Midtrans',
            'active' => true,
            'plan' => 'starter',
            'trial_ends_at' => now()->subDay(),
        ]);
        $admin = $this->admin($store->id);
        $this->actingAs($admin, 'admin');

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::sequence()
                ->push([
                    'token' => 'snap-token-abc',
                    'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-abc',
                ], 201)
                ->push(['error_messages' => ['Unauthorized']], 401),
        ]);

        $this->post('/admin/billing/checkout', [
            'plan' => 'pro',
            'payment_method' => 'qris',
        ])->assertRedirect('/admin?tab=langganan')->assertSessionHas('success');

        $invoice = StoreInvoice::where('store_id', $store->id)->firstOrFail();
        $this->assertSame('https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-abc', $invoice->checkout_url);
        $this->assertSame('snap-token-abc', $invoice->payment_reference);

        $this->get('/admin?tab=langganan')
            ->assertOk()
            ->assertSee('https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-abc', false)
            ->assertSee('Bayar Sekarang', false);

        // Gateway HTTP error cleans up pending invoice and surfaces validation error cleanly.
        $this->post('/admin/billing/checkout', [
            'plan' => 'bisnis',
            'payment_method' => 'va_bca',
        ])->assertSessionHasErrors('plan');

        $this->assertSame(1, StoreInvoice::where('store_id', $store->id)->count());
    }

    public function test_xendit_checkout_creates_invoice_with_invoice_url(): void
    {
        config()->set('services.billing.gateway', 'xendit');
        config()->set('services.billing.xendit.secret_key', 'xnd_development_test123');
        config()->set('services.billing.xendit.callback_token', 'xnd_cb_token_123');

        $store = Store::create([
            'slug' => 'warung-xendit',
            'name' => 'Warung Xendit',
            'active' => true,
            'plan' => 'starter',
            'trial_ends_at' => now()->subDay(),
        ]);
        $admin = $this->admin($store->id);
        $this->actingAs($admin, 'admin');

        Http::fake([
            'https://api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv_xendit_999',
                'invoice_url' => 'https://checkout-staging.xendit.co/web/inv_xendit_999',
            ], 200),
        ]);

        $this->post('/admin/billing/checkout', [
            'plan' => 'bisnis',
            'payment_method' => 'qris',
        ])->assertRedirect('/admin?tab=langganan')->assertSessionHas('success');

        $invoice = StoreInvoice::where('store_id', $store->id)->firstOrFail();
        $this->assertSame('https://checkout-staging.xendit.co/web/inv_xendit_999', $invoice->checkout_url);
        $this->assertSame('inv_xendit_999', $invoice->payment_reference);
    }

    public function test_midtrans_webhook_verifies_sha512_signature_and_updates_plan(): void
    {
        config()->set('services.billing.midtrans.server_key', 'SB-Mid-server-secret');

        $store = Store::create([
            'slug' => 'kedai-snap',
            'name' => 'Kedai Snap',
            'active' => true,
            'plan' => 'starter',
            'trial_ends_at' => now()->subDay(),
        ]);

        $invoice = StoreInvoice::create([
            'invoice_number' => 'INV-20261226-MID01',
            'store_id' => $store->id,
            'plan' => 'pro',
            'amount' => 49000,
            'status' => 'pending',
            'payment_method' => 'qris',
        ]);

        $expiredInvoice = StoreInvoice::create([
            'invoice_number' => 'INV-20261226-MID02',
            'store_id' => $store->id,
            'plan' => 'bisnis',
            'amount' => 99000,
            'status' => 'pending',
            'payment_method' => 'va_bca',
        ]);

        // Invalid signature rejected.
        $this->postJson('/api/billing/webhook', [
            'order_id' => $invoice->invoice_number,
            'status_code' => '200',
            'gross_amount' => '49000.00',
            'signature_key' => 'tampered',
            'transaction_status' => 'settlement',
        ])->assertStatus(401);

        // Pending keeps status unchanged.
        $validSig = hash('sha512', $invoice->invoice_number.'201'.'49000.00'.'SB-Mid-server-secret');
        $this->postJson('/api/billing/webhook', [
            'order_id' => $invoice->invoice_number,
            'status_code' => '201',
            'gross_amount' => '49000.00',
            'signature_key' => $validSig,
            'transaction_status' => 'pending',
            'payment_type' => 'qris',
        ])->assertOk()->assertJson(['status' => 'pending']);
        $this->assertSame('pending', $invoice->fresh()->status);

        // Settlement activates Pro plan.
        $settledSig = hash('sha512', $invoice->invoice_number.'200'.'49000.00'.'SB-Mid-server-secret');
        $this->postJson('/api/billing/webhook', [
            'order_id' => $invoice->invoice_number,
            'status_code' => '200',
            'gross_amount' => '49000.00',
            'signature_key' => $settledSig,
            'transaction_status' => 'settlement',
            'payment_type' => 'qris',
            'transaction_id' => 'mid-tx-001',
        ])->assertOk()->assertJson(['status' => 'paid']);

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('mid-tx-001', $invoice->fresh()->payment_reference);
        $this->assertSame('pro', $store->fresh()->plan);

        // Expire marks second invoice expired.
        $expireSig = hash('sha512', $expiredInvoice->invoice_number.'407'.'99000.00'.'SB-Mid-server-secret');
        $this->postJson('/api/billing/webhook', [
            'order_id' => $expiredInvoice->invoice_number,
            'status_code' => '407',
            'gross_amount' => '99000.00',
            'signature_key' => $expireSig,
            'transaction_status' => 'expire',
        ])->assertOk()->assertJson(['status' => 'expired']);

        $this->assertSame('expired', $expiredInvoice->fresh()->status);
    }

    public function test_xendit_webhook_verifies_callback_token_and_updates_plan(): void
    {
        config()->set('services.billing.xendit.callback_token', 'xnd-token-secret');

        $store = Store::create([
            'slug' => 'kedai-xendit',
            'name' => 'Kedai Xendit',
            'active' => true,
            'plan' => 'starter',
            'trial_ends_at' => now()->subDay(),
        ]);

        $invoice = StoreInvoice::create([
            'invoice_number' => 'INV-20261226-XND01',
            'store_id' => $store->id,
            'plan' => 'bisnis',
            'amount' => 99000,
            'status' => 'pending',
            'payment_method' => 'qris',
        ]);

        // Bad token rejected.
        $this->withHeader('X-CALLBACK-TOKEN', 'wrong-token')
            ->postJson('/api/billing/webhook', [
                'external_id' => $invoice->invoice_number,
                'status' => 'PAID',
            ])
            ->assertStatus(401);

        // Valid token settles invoice.
        $this->withHeader('X-CALLBACK-TOKEN', 'xnd-token-secret')
            ->postJson('/api/billing/webhook', [
                'external_id' => $invoice->invoice_number,
                'status' => 'PAID',
                'payment_method' => 'QRIS',
                'id' => 'xnd_paid_777',
            ])
            ->assertOk()
            ->assertJson([
                'invoice_number' => $invoice->invoice_number,
                'status' => 'paid',
            ]);

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('bisnis', $store->fresh()->plan);
    }

    public function test_saas_check_command_validates_readiness_and_strict_mode(): void
    {
        config()->set('services.billing.gateway', 'demo');
        config()->set('store.order_lookup', false);

        // Demo passes non-strict check (with warnings), fails --strict.
        $this->artisan('saas:check')->assertExitCode(0);
        $this->artisan('saas:check --strict')->assertExitCode(1);

        // Order lookup enabled without endpoint fails.
        config()->set('store.order_lookup', true);
        config()->set('services.whatsapp_otp.endpoint', '');
        $this->artisan('saas:check')->assertExitCode(1);

        // Midtrans missing keys fails.
        config()->set('store.order_lookup', false);
        config()->set('services.billing.gateway', 'midtrans');
        config()->set('services.billing.midtrans.server_key', '');
        $this->artisan('saas:check')->assertExitCode(1);

        // Configured Midtrans + mailer + OTP endpoint passes.
        config()->set('services.billing.midtrans.server_key', 'SB-Mid-server-ok');
        config()->set('services.billing.midtrans.client_key', 'SB-Mid-client-ok');
        config()->set('mail.default', 'smtp');
        config()->set('store.order_lookup', true);
        config()->set('services.whatsapp_otp.endpoint', 'https://otp.example.com/send');
        $this->artisan('saas:check')->assertExitCode(0);
    }
}
