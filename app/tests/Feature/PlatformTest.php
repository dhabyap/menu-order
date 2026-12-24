<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use App\Models\StoreApplication;
use App\Support\CurrentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PlatformTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentStore::set(null);
    }

    public function test_store_admins_and_guests_cannot_reach_the_panel(): void
    {
        $routes = ['/platform', '/platform/system', '/platform/stores/1'];

        foreach ($routes as $route) {
            $this->get($route)->assertRedirect('/admin/login');
        }

        $this->actingAs($this->admin(), 'admin');
        foreach ($routes as $route) {
            $this->get($route)->assertForbidden();
        }
        $this->post('/platform/stores', [])->assertForbidden();
        $this->post('/platform/stores/1/open')->assertForbidden();
        $this->post('/platform/stores/1/admins', ['email' => 'x@example.test'])->assertForbidden();
    }

    public function test_platform_admin_signs_in_and_lands_on_the_panel(): void
    {
        $this->platformAdmin();

        $this->post('/admin/login', ['email' => 'platform@example.test', 'password' => 'rahasia-sekali'])->assertRedirect('/admin');
        $this->get('/admin')->assertRedirect('/platform');
        $this->get('/platform')->assertOk()->assertSee('Semua toko');
        $this->getJson('/admin/orders')->assertStatus(409);
    }

    public function test_env_account_becomes_a_platform_admin(): void
    {
        config(['admin.email' => 'operator@example.test', 'admin.password' => 'dari-env-server']);

        $this->post('/admin/login', ['email' => 'operator@example.test', 'password' => 'dari-env-server'])->assertRedirect('/admin');

        $this->assertTrue(Admin::where('email', 'operator@example.test')->firstOrFail()->isPlatformAdmin());
    }

    public function test_creating_a_store_from_an_application(): void
    {
        $this->post('/daftar', ['store_name' => 'Roti Enak', 'owner_name' => 'Rani', 'whatsapp' => '0812-3456-7890'])->assertSessionHas('applied');
        $application = StoreApplication::firstOrFail();
        $this->assertSame('6281234567890', $application->whatsapp);

        $this->actingAs($this->platformAdmin(), 'admin');
        $this->get('/platform?pengajuan='.$application->id)->assertSee('value="roti-enak"', false);
        $response = $this->post('/platform/stores', [
            'application_id' => $application->id, 'name' => 'Roti Enak', 'slug' => 'roti-enak', 'email' => 'Rani@Example.test', 'whatsapp' => '6281234567890',
        ])->assertSessionHasNoErrors();

        $store = Store::where('slug', 'roti-enak')->firstOrFail();
        $password = $response->getSession()->get('credentials')['password'];
        $this->assertTrue(Hash::check($password, Admin::where('email', 'rani@example.test')->where('store_id', $store->id)->firstOrFail()->password));
        $this->assertSame('done', $application->fresh()->status);
        $this->get("/platform/stores/{$store->id}")->assertSee($password);
        $this->get("/platform/stores/{$store->id}")->assertDontSee($password);

        $this->post('/platform/stores', ['name' => 'X', 'slug' => 'roti-enak', 'email' => 'y@example.test'])->assertSessionHasErrors('slug', null, 'create');
        $this->post('/platform/stores', ['name' => 'X', 'slug' => 'platform', 'email' => 'y@example.test'])->assertSessionHasErrors('slug', null, 'create');
        $this->assertDatabaseCount('stores', 2);
    }

    public function test_opened_store_is_the_only_one_that_changes(): void
    {
        $other = Store::create(['slug' => 'kopi', 'name' => 'Kopi', 'active' => true]);
        $this->actingAs($this->platformAdmin(), 'admin');
        $settings = ['store_name' => 'Kopi Baru', 'delivery_fee' => 0, 'hero_heading' => 'Halo', 'hero_description' => 'Hai'];

        $this->post("/platform/stores/{$other->id}/open")->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertSee('sebagai admin platform');

        // A form from a tab that still shows store 1.
        $this->post('/admin/settings', ['_store' => 1] + $settings)->assertStatus(409);
        $this->assertDatabaseCount('store_settings', 0);

        $this->post('/admin/settings', ['_store' => $other->id] + $settings)->assertSessionHasNoErrors();
        $this->assertSame([$other->id], DB::table('store_settings')->distinct()->pluck('store_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame('Kopi Baru', $other->fresh()->name);
    }

    public function test_managing_store_admins(): void
    {
        $admin = $this->admin();
        $other = Store::create(['slug' => 'kopi', 'name' => 'Kopi', 'active' => true]);
        $this->actingAs($this->platformAdmin(), 'admin');

        $this->post("/platform/stores/{$other->id}/admins/{$admin->id}/password")->assertNotFound();
        $this->delete("/platform/stores/{$other->id}/admins/{$admin->id}")->assertNotFound();
        $this->delete('/platform/stores/1/admins/'.$this->platformAdmin()->id)->assertNotFound();

        $password = $this->post("/platform/stores/1/admins/{$admin->id}/password")->getSession()->get('credentials')['password'];
        $this->assertTrue(Hash::check($password, $admin->fresh()->password));

        $this->post("/platform/stores/{$other->id}/admins", ['email' => 'baru@example.test'])->assertSessionHas('credentials');
        $this->assertDatabaseHas('admins', ['email' => 'baru@example.test', 'store_id' => $other->id, 'is_platform' => false]);

        $this->put("/platform/stores/{$other->id}", ['slug' => 'kopi-baru'])->assertSessionHasNoErrors();
        $this->assertFalse($other->fresh()->active);
        $this->get('/kopi-baru')->assertNotFound();
    }

    public function test_admin_changes_their_own_password(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'admin');

        $this->put('/admin/account', ['email' => $admin->email, 'current_password' => 'salah', 'password' => 'kata-sandi-baru', 'password_confirmation' => 'kata-sandi-baru'])
            ->assertSessionHasErrors('current_password', null, 'account');
        $this->assertTrue(Hash::check('rahasia-sekali', $admin->fresh()->password));

        $this->put('/admin/account', ['email' => 'baru@example.test', 'current_password' => 'rahasia-sekali', 'password' => 'kata-sandi-baru', 'password_confirmation' => 'kata-sandi-baru'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('kata-sandi-baru', $admin->fresh()->password));
        $this->assertSame('baru@example.test', $admin->fresh()->email);
    }

    public function test_landing_lists_only_stores_that_can_take_orders(): void
    {
        $closed = Store::create(['slug' => 'tutup', 'name' => 'Toko Tutup', 'active' => false]);
        Store::create(['slug' => 'kosong', 'name' => 'Toko Kosong', 'active' => true]);
        foreach ([1, $closed->id] as $id) {
            DB::table('products')->insert(['store_id' => $id, 'name' => 'Teh', 'price' => 1000, 'available' => true]);
        }

        $this->get('/')->assertOk()->assertSee(url('/toko'))->assertDontSee('Toko Tutup')->assertDontSee('Toko Kosong');
    }

    public function test_application_form_rejects_bad_numbers_and_ignores_bots(): void
    {
        $this->post('/daftar', ['store_name' => 'A', 'owner_name' => 'B', 'whatsapp' => '123'])->assertSessionHasErrors('whatsapp');
        $this->post('/daftar', ['store_name' => 'A', 'owner_name' => 'B', 'whatsapp' => '081234567890', 'website' => 'http://spam.test'])->assertSessionHas('applied');
        $this->assertDatabaseCount('store_applications', 0);
    }

    public function test_backup_contains_the_rows(): void
    {
        DB::table('products')->insert(['store_id' => 1, 'name' => "Es 'Teh' Manis", 'price' => 1000]);
        $directory = storage_path('app/backups');
        $before = glob($directory.'/*.sql') ?: [];

        $this->artisan('backup:database')->assertSuccessful();

        $created = array_values(array_diff(glob($directory.'/*.sql') ?: [], $before));
        $this->assertNotEmpty($created);
        $sql = file_get_contents($created[0]);
        array_map('unlink', $created);
        $this->assertStringContainsString('CREATE TABLE', $sql);
        $this->assertStringContainsString('Teh', $sql);
        $this->assertStringNotContainsString('Warning', $sql);
    }
}
