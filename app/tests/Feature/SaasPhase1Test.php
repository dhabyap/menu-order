<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use App\Notifications\AdminResetPasswordNotification;
use App\Support\CurrentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SaasPhase1Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentStore::set(null);
    }

    public function test_admin_can_request_and_complete_password_reset(): void
    {
        Notification::fake();

        $admin = Admin::create([
            'store_id' => 1,
            'email' => 'owner@example.test',
            'password' => 'old-password-123',
        ]);

        $this->get('/admin/login')->assertOk()->assertSee('Lupa kata sandi?');
        $this->get('/admin/forgot-password')->assertOk()->assertSee('Lupa Kata Sandi');

        // Unknown email still returns a neutral message without sending mail.
        $this->post('/admin/forgot-password', ['email' => 'unknown@example.test'])
            ->assertRedirect()
            ->assertSessionHas('success');
        Notification::assertNothingSent();

        // Registered email receives reset link notification.
        $this->post('/admin/forgot-password', ['email' => 'OWNER@example.test'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $token = null;
        Notification::assertSentTo($admin, AdminResetPasswordNotification::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });
        $this->assertNotNull($token);

        $this->get("/admin/reset-password/{$token}?email=owner@example.test")
            ->assertOk()
            ->assertSee('Atur Ulang Kata Sandi');

        $this->post('/admin/reset-password', [
            'token' => $token,
            'email' => 'owner@example.test',
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])->assertRedirect('/admin/login')->assertSessionHas('success');

        $this->assertTrue(Hash::check('new-secure-password', $admin->fresh()->password));
        $this->post('/admin/login', ['email' => 'owner@example.test', 'password' => 'new-secure-password'])
            ->assertRedirect('/admin');
    }

    public function test_product_views_are_scoped_to_current_store(): void
    {
        $storeTwo = Store::create(['slug' => 'kopi-dua', 'name' => 'Kopi Dua', 'active' => true]);

        foreach ([1, $storeTwo->id] as $storeId) {
            $catId = DB::table('categories')->insertGetId(['store_id' => $storeId, 'name' => 'Minuman', 'slug' => 'minuman']);
            DB::table('products')->insert([
                'store_id' => $storeId,
                'category_id' => $catId,
                'prototype_id' => "item-{$storeId}",
                'name' => "Item {$storeId}",
                'price' => 15000,
                'options' => '[]',
                'labels' => '[]',
                'available' => true,
            ]);
        }

        $this->postJson('/toko/api/products/view', ['product_id' => 'item-1'], ['X-Session-ID' => 'sess-a'])
            ->assertStatus(202);
        $this->postJson('/kopi-dua/api/products/view', ['product_id' => "item-{$storeTwo->id}"], ['X-Session-ID' => 'sess-b'])
            ->assertStatus(202);

        $this->assertSame(1, DB::table('product_views')->where('store_id', 1)->count());
        $this->assertSame(1, DB::table('product_views')->where('store_id', $storeTwo->id)->count());

        $this->getJson('/toko/api/products')->assertJsonPath('0.views_7d', 1);
        $this->getJson('/kopi-dua/api/products')->assertJsonPath('0.views_7d', 1);
    }

    public function test_unlisted_store_is_hidden_from_landing_but_accessible_by_url(): void
    {
        $store = Store::create([
            'slug' => 'rahasia-kafe',
            'name' => 'Rahasia Kafe',
            'active' => true,
            'show_on_landing' => true,
        ]);
        DB::table('store_settings')->insert([
            'store_id' => $store->id,
            'key' => 'store_name',
            'value' => 'Rahasia Kafe',
        ]);
        $catId = DB::table('categories')->insertGetId(['store_id' => $store->id, 'name' => 'Kopi', 'slug' => 'kopi']);
        DB::table('products')->insert([
            'store_id' => $store->id,
            'category_id' => $catId,
            'prototype_id' => 'espresso',
            'name' => 'Espresso',
            'price' => 18000,
            'options' => '[]',
            'labels' => '[]',
            'available' => true,
        ]);

        $this->get('/')->assertOk()->assertSee('Rahasia Kafe');

        $this->actingAs($this->platformAdmin(), 'admin');
        $this->put("/platform/stores/{$store->id}", [
            'slug' => 'rahasia-kafe',
            'active' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($store->fresh()->show_on_landing);
        $this->get('/')->assertOk()->assertDontSee('Rahasia Kafe');
        $this->get('/rahasia-kafe')->assertOk()->assertSee('Rahasia Kafe');
        $this->getJson('/rahasia-kafe/api/products')->assertOk()->assertJsonPath('0.name', 'Espresso');
        $this->get('/platform?status=hidden')->assertOk()->assertSee('Rahasia Kafe');
    }

    public function test_platform_stores_index_supports_search_and_pagination(): void
    {
        $this->actingAs($this->platformAdmin(), 'admin');

        for ($i = 1; $i <= 18; $i++) {
            Store::create([
                'slug' => "kedai-{$i}",
                'name' => "Kedai Nomor {$i}",
                'active' => true,
            ]);
        }

        $this->get('/platform')
            ->assertOk()
            ->assertSee('Halaman 1 dari 2')
            ->assertSee('Kedai Nomor 1');

        $this->get('/platform?page=2')
            ->assertOk()
            ->assertSee('Halaman 2 dari 2')
            ->assertSee('Kedai Nomor 18');

        $this->get('/platform?q=Nomor+18')
            ->assertOk()
            ->assertSee('Kedai Nomor 18')
            ->assertDontSee('Kedai Nomor 2');
    }

    public function test_legal_and_faq_pages_render_and_are_reserved_slugs(): void
    {
        $this->get('/bantuan')->assertOk()->assertSee('Bantuan');
        $this->get('/syarat-ketentuan')->assertOk()->assertSee('Syarat');
        $this->get('/kebijakan-privasi')->assertOk()->assertSee('Kebijakan Privasi');

        $this->actingAs($this->platformAdmin(), 'admin');
        $this->post('/platform/stores', [
            'name' => 'Tes',
            'slug' => 'syarat-ketentuan',
            'email' => 'tes@example.test',
        ])->assertSessionHasErrors('slug', null, 'create');
    }
}
