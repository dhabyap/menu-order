<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use App\Support\ActiveStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * F-065: many stores per admin, store switching, and new admin accounts.
 */
class AdminStoreManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $email = 'owner@example.test'): Admin
    {
        return Admin::create(['email' => $email, 'password' => 'secret-password']);
    }

    private function linkStore(Admin $admin, Store $store, string $role = 'owner'): void
    {
        DB::table('admin_store')->insertOrIgnore([
            'admin_id' => $admin->id,
            'store_id' => $store->id,
            'role' => $role,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function settingsFor(int $storeId): array
    {
        return DB::table('store_settings')->where('store_id', $storeId)->pluck('value', 'key')->all();
    }

    public function test_admin_can_create_multiple_stores_with_unique_slugs(): void
    {
        $admin = $this->admin();
        $this->linkStore($admin, Store::findOrFail(Store::DEFAULT_ID));

        $this->actingAs($admin, 'admin')
            ->post('/admin/stores', ['name' => 'Racik Tea Cabang Dua'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($admin, 'admin')
            ->post('/admin/stores', ['name' => 'Racik Tea Cabang Tiga', 'slug' => 'cabang-tiga'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('stores', ['slug' => 'racik-tea-cabang-dua']);
        $this->assertDatabaseHas('stores', ['slug' => 'cabang-tiga']);
        $this->assertSame(3, Store::count());

        // The creator owns every store it creates.
        $created = Store::where('slug', 'cabang-tiga')->firstOrFail();
        $this->assertSame($admin->id, $created->owner_admin_id);
        $this->assertDatabaseHas('admin_store', [
            'admin_id' => $admin->id,
            'store_id' => $created->id,
            'role' => 'owner',
        ]);

        // New stores receive their own settings rows so the catalog renders.
        $this->assertSame('Racik Tea Cabang Tiga', $this->settingsFor($created->id)['store_name'] ?? null);
    }

    public function test_store_slug_must_be_unique_and_not_reserved(): void
    {
        $admin = $this->admin();
        $this->linkStore($admin, Store::findOrFail(Store::DEFAULT_ID));

        $this->actingAs($admin, 'admin')
            ->post('/admin/stores', ['name' => 'Kedai Baru', 'slug' => 'admin'])
            ->assertSessionHasErrors('slug');

        $this->actingAs($admin, 'admin')
            ->post('/admin/stores', ['name' => 'Kedai Baru', 'slug' => Store::findOrFail(Store::DEFAULT_ID)->slug])
            ->assertSessionHasErrors('slug');

        $this->assertSame(1, Store::count());
    }

    public function test_admin_can_switch_active_store_and_dashboard_follows_it(): void
    {
        $admin = $this->admin();
        $default = Store::findOrFail(Store::DEFAULT_ID);
        $this->linkStore($admin, $default);

        $this->actingAs($admin, 'admin')
            ->post('/admin/stores', ['name' => 'Cabang Dua', 'slug' => 'cabang-dua'])
            ->assertSessionHasNoErrors();

        $second = Store::where('slug', 'cabang-dua')->firstOrFail();

        // Creating a store makes it active.
        $this->assertSame($second->id, session(ActiveStore::SESSION_KEY));

        // Give the second store its own category + product.
        $categoryId = DB::table('categories')->insertGetId([
            'store_id' => $second->id,
            'name' => 'Signature',
            'slug' => 'signature',
            'sort_order' => 1,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('products')->insert([
            'store_id' => $second->id,
            'category_id' => $categoryId,
            'name' => 'Es Teh Cabang Dua',
            'price' => 12000,
            'available' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin, 'admin')
            ->get('/admin')
            ->assertOk()
            ->assertSee('Es Teh Cabang Dua')
            ->assertDontSee('Es Teh Cabang Satu');

        // Switch back to the default store.
        $this->actingAs($admin, 'admin')
            ->post('/admin/stores/'.$default->id.'/activate')
            ->assertRedirect();

        $this->assertSame($default->id, session(ActiveStore::SESSION_KEY));

        $this->actingAs($admin, 'admin')
            ->get('/admin')
            ->assertOk()
            ->assertDontSee('Es Teh Cabang Dua');
    }

    public function test_admin_cannot_activate_a_store_it_cannot_access(): void
    {
        $owner = $this->admin('owner@example.test');
        $outsider = $this->admin('outsider@example.test');

        $this->linkStore($owner, Store::findOrFail(Store::DEFAULT_ID));

        $this->actingAs($outsider, 'admin')
            ->post('/admin/stores/'.Store::DEFAULT_ID.'/activate')
            ->assertForbidden();
    }

    public function test_new_admin_accounts_are_created_with_hashed_passwords_and_can_log_in(): void
    {
        $owner = $this->admin('owner@example.test');
        $this->linkStore($owner, Store::findOrFail(Store::DEFAULT_ID));

        $this->actingAs($owner, 'admin')
            ->post('/admin/admins', [
                'email' => 'staff@example.test',
                'password' => 'staff-password',
                'password_confirmation' => 'staff-password',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $staff = Admin::where('email', 'staff@example.test')->firstOrFail();

        $this->assertNotSame('staff-password', $staff->password);
        $this->assertTrue(Hash::check('staff-password', $staff->password));

        // The new account is linked to the active store.
        $this->assertDatabaseHas('admin_store', [
            'admin_id' => $staff->id,
            'store_id' => Store::DEFAULT_ID,
        ]);

        // And it can actually authenticate.
        $this->post('/admin/login', [
            'email' => 'staff@example.test',
            'password' => 'staff-password',
        ])->assertRedirect('/admin');

        $this->assertAuthenticatedAs($staff, 'admin');
    }

    public function test_store_creation_requires_an_authenticated_admin(): void
    {
        $this->post('/admin/stores', ['name' => 'Tanpa Izin'])->assertRedirect('/admin/login');

        $this->assertSame(1, Store::count());
    }
}
