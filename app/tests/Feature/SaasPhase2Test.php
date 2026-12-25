<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use App\Notifications\NewStoreApplicationNotification;
use App\Notifications\StoreWelcomeNotification;
use App\Support\CurrentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SaasPhase2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentStore::set(null);
    }

    public function test_owner_can_self_register_a_new_store_and_verify_email(): void
    {
        Notification::fake();

        $this->get('/register')->assertOk()->assertSee('Buat Toko Baru');

        $response = $this->post('/register', [
            'name' => 'Warung Kopi Nusantara',
            'slug' => 'warung-kopi',
            'whatsapp' => '0812-3456-7890',
            'email' => 'Owner@WarungKopi.id',
            'password' => 'rahasia-1234',
            'password_confirmation' => 'rahasia-1234',
            'terms' => '1',
        ]);

        $response->assertRedirect('/admin');

        $store = Store::where('slug', 'warung-kopi')->firstOrFail();
        $this->assertSame('Warung Kopi Nusantara', $store->name);
        $this->assertTrue($store->active);
        $this->assertTrue($store->show_on_landing);

        $admin = Admin::where('email', 'owner@warungkopi.id')->firstOrFail();
        $this->assertSame($store->id, $admin->store_id);
        $this->assertFalse($admin->hasVerifiedEmail());
        $this->assertAuthenticatedAs($admin, 'admin');

        $this->assertSame(
            '6281234567890',
            DB::table('store_settings')->where('store_id', $store->id)->where('key', 'whatsapp')->value('value'),
        );

        Notification::assertSentTo($admin, StoreWelcomeNotification::class);

        // Dashboard shows verification reminder until verified.
        $this->get('/admin')->assertOk()->assertSee('belum diverifikasi');

        // Storefront is immediately reachable.
        $this->get('/warung-kopi')->assertOk()->assertSee('Warung Kopi Nusantara');

        // Resend verification email.
        $this->post('/admin/email/verification-notification')->assertRedirect()->assertSessionHas('success');
        Notification::assertSentToTimes($admin, StoreWelcomeNotification::class, 2);

        // Signed verification URL marks email verified.
        $verifyUrl = URL::temporarySignedRoute('admin.verification.verify', now()->addMinutes(30), [
            'id' => $admin->id,
            'hash' => sha1($admin->email),
        ]);
        $this->get($verifyUrl)->assertRedirect('/admin')->assertSessionHas('success');
        $this->assertTrue($admin->fresh()->hasVerifiedEmail());
    }

    public function test_self_registration_validates_slug_terms_and_ignores_bots(): void
    {
        $this->post('/register', [
            'name' => 'Bot Cafe',
            'slug' => 'bot-cafe',
            'email' => 'bot@example.test',
            'password' => 'rahasia-1234',
            'password_confirmation' => 'rahasia-1234',
            'terms' => '1',
            'website' => 'https://spam.example',
        ])->assertRedirect('/');
        $this->assertDatabaseMissing('stores', ['slug' => 'bot-cafe']);

        $this->post('/register', [
            'name' => 'Toko Harga',
            'slug' => 'harga',
            'email' => 'harga@example.test',
            'password' => 'rahasia-1234',
            'password_confirmation' => 'rahasia-1234',
        ])->assertSessionHasErrors(['slug', 'terms']);
    }

    public function test_platform_admins_receive_notification_on_new_store_application(): void
    {
        Notification::fake();

        $platformAdmin = $this->platformAdmin();

        $this->post('/daftar', [
            'store_name' => 'Bakmi Jaya',
            'owner_name' => 'Budi',
            'whatsapp' => '081398765432',
        ])->assertSessionHas('applied');

        Notification::assertSentTo($platformAdmin, NewStoreApplicationNotification::class);
    }

    public function test_pricing_page_and_landing_display_plans(): void
    {
        $this->get('/harga')
            ->assertOk()
            ->assertSee('Starter')
            ->assertSee('Pro')
            ->assertSee('Bisnis')
            ->assertSee('Rp49.000');

        $this->get('/')
            ->assertOk()
            ->assertSee('Buat toko gratis')
            ->assertSee('Rp49.000');

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Daftar gratis sekarang');
    }
}
