<?php

namespace Tests\Feature;

use App\Console\Commands\BackupDatabase;
use App\Models\Admin;
use App\Models\Store;
use App\Support\ActiveStore;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * F-066: dashboard queries and admin actions are isolated per store.
 */
class MultiStoreIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $email = 'owner@example.test'): Admin
    {
        return Admin::create(['email' => $email, 'password' => 'secret-password']);
    }

    private function makeStore(string $name, string $slug, ?Admin $owner = null): Store
    {
        return Store::create([
            'name' => $name,
            'slug' => $slug,
            'owner_admin_id' => $owner?->id,
            'is_active' => true,
        ]);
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

    private function actAs(Admin $admin, int $storeId): static
    {
        $this->actingAs($admin, 'admin');
        $this->withSession([ActiveStore::SESSION_KEY => $storeId]);

        return $this;
    }

    private function seedSetting(int $storeId, string $key, string $value): void
    {
        DB::table('store_settings')->insert([
            'store_id' => $storeId,
            'key' => $key,
            'value' => $value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedCategory(int $storeId, string $name, int $sortOrder = 1): int
    {
        return DB::table('categories')->insertGetId([
            'store_id' => $storeId,
            'name' => $name,
            'slug' => Str::slug($name),
            'sort_order' => $sortOrder,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedProduct(int $storeId, string $name): int
    {
        return DB::table('products')->insertGetId([
            'store_id' => $storeId,
            'category_id' => $this->seedCategory($storeId, $name.' kategori'),
            'name' => $name,
            'price' => 10000,
            'available' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedOrder(int $storeId, string $code): int
    {
        return DB::table('orders')->insertGetId([
            'store_id' => $storeId,
            'code' => $code,
            'customer_name' => 'Pelanggan '.$code,
            'phone' => '081234567890',
            'service' => 'Ambil',
            'subtotal' => 10000,
            'service_fee' => 0,
            'total' => 10000,
            'status' => 'pending',
            'items' => json_encode([['name' => 'Teh', 'quantity' => 1, 'unit_price' => 10000]]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function productPayload(string $name, string $category): array
    {
        return [
            'name' => $name,
            'category' => $category,
            'price' => 10000,
            'options_json' => '[]',
        ];
    }

    public function test_dashboard_only_lists_data_of_the_active_store(): void
    {
        $admin = $this->admin();
        $storeA = Store::findOrFail(Store::DEFAULT_ID);
        $storeB = $this->makeStore('Toko B', 'toko-b');
        $this->linkStore($admin, $storeA);
        $this->linkStore($admin, $storeB);

        $this->seedSetting($storeA->id, 'store_name', 'Toko A');
        $this->seedSetting($storeB->id, 'store_name', 'Toko B');

        $this->seedProduct($storeA->id, 'Produk Hanya A');
        $this->seedProduct($storeB->id, 'Produk Hanya B');
        $this->seedOrder($storeA->id, 'ORD-A-1');
        $this->seedOrder($storeB->id, 'ORD-B-1');

        $this->actAs($admin, $storeA->id)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Produk Hanya A')
            ->assertDontSee('Produk Hanya B')
            ->assertSee('ORD-A-1')
            ->assertDontSee('ORD-B-1')
            ->assertSee('<title>Dashboard Pengelola · Toko A</title>', false);

        $this->actAs($admin, $storeB->id)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Produk Hanya B')
            ->assertDontSee('Produk Hanya A')
            ->assertSee('ORD-B-1')
            ->assertDontSee('ORD-A-1')
            ->assertSee('<title>Dashboard Pengelola · Toko B</title>', false);
    }

    public function test_products_of_another_store_cannot_be_read_or_changed(): void
    {
        $admin = $this->admin();
        $storeA = Store::findOrFail(Store::DEFAULT_ID);
        $storeB = $this->makeStore('Toko B', 'toko-b');
        $this->linkStore($admin, $storeA);

        $bProduct = $this->seedProduct($storeB->id, 'Produk B');

        $this->actAs($admin, $storeA->id);

        $this->put('/admin/products/'.$bProduct, $this->productPayload('Diubah', 'Minuman'))->assertNotFound();
        $this->patch('/admin/products/'.$bProduct)->assertNotFound();
        $this->delete('/admin/products/'.$bProduct)->assertNotFound();

        $this->assertDatabaseHas('products', [
            'id' => $bProduct,
            'name' => 'Produk B',
            'available' => true,
        ]);

        $this->patch('/admin/products/reorder', ['order' => [$bProduct]])->assertSessionHasErrors('order.0');
        $this->assertSame(1, (int) DB::table('products')->where('id', $bProduct)->value('sort_order'));
    }

    public function test_categories_of_another_store_cannot_be_read_or_changed(): void
    {
        $admin = $this->admin();
        $storeA = Store::findOrFail(Store::DEFAULT_ID);
        $storeB = $this->makeStore('Toko B', 'toko-b');
        $this->linkStore($admin, $storeA);

        $aCategory = $this->seedCategory($storeA->id, 'Kategori A');
        $aTarget = $this->seedCategory($storeA->id, 'Target A');
        $bCategory = $this->seedCategory($storeB->id, 'Kategori B');

        $this->actAs($admin, $storeA->id);

        $this->get('/admin/categories')
            ->assertOk()
            ->assertSee('Kategori A')
            ->assertDontSee('Kategori B');

        $this->put('/admin/categories/'.$bCategory, ['name' => 'Diubah'])->assertNotFound();
        $this->delete('/admin/categories/'.$bCategory)->assertNotFound();

        $this->postJson('/admin/categories/merge', [
            'ids' => [$aCategory, $bCategory],
            'target_id' => $aTarget,
        ])->assertStatus(422)->assertJsonValidationErrors('ids.1');

        $this->patchJson('/admin/categories/reorder', ['order' => [$bCategory]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('order.0');

        $this->assertDatabaseHas('categories', ['id' => $bCategory, 'name' => 'Kategori B']);
        $this->assertSame(1, (int) DB::table('categories')->where('id', $bCategory)->value('sort_order'));
    }

    public function test_category_names_are_unique_per_store(): void
    {
        $admin = $this->admin();
        $storeA = Store::findOrFail(Store::DEFAULT_ID);
        $storeB = $this->makeStore('Toko B', 'toko-b');
        $this->linkStore($admin, $storeA);
        $this->linkStore($admin, $storeB);

        $this->actAs($admin, $storeA->id);
        $this->postJson('/admin/categories', ['name' => 'Teh'])->assertCreated();
        $this->postJson('/admin/categories', ['name' => 'Teh'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');

        $this->actAs($admin, $storeB->id);
        $this->postJson('/admin/categories', ['name' => 'Teh'])->assertCreated();

        $this->assertSame(2, DB::table('categories')->where('name', 'Teh')->count());
        $this->assertSame(1, DB::table('categories')->where('store_id', $storeA->id)->where('name', 'Teh')->count());
        $this->assertSame(1, DB::table('categories')->where('store_id', $storeB->id)->where('name', 'Teh')->count());
    }

    public function test_products_and_their_categories_are_created_in_the_active_store(): void
    {
        $admin = $this->admin();
        $storeA = Store::findOrFail(Store::DEFAULT_ID);
        $storeB = $this->makeStore('Toko B', 'toko-b');
        $this->linkStore($admin, $storeA);
        $this->linkStore($admin, $storeB);

        $this->actAs($admin, $storeA->id);
        $this->post('/admin/products', $this->productPayload('Menu A', 'Teh'))->assertSessionHasNoErrors();

        $this->actAs($admin, $storeB->id);
        $this->post('/admin/products', $this->productPayload('Menu B', 'Teh'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['store_id' => $storeA->id, 'name' => 'Menu A']);
        $this->assertDatabaseHas('products', ['store_id' => $storeB->id, 'name' => 'Menu B']);

        // The same category name exists once per store, not shared.
        $this->assertSame(2, DB::table('categories')->where('name', 'Teh')->count());
        $this->assertSame(1, DB::table('categories')->where('store_id', $storeA->id)->where('slug', 'teh')->count());
        $this->assertSame(1, DB::table('categories')->where('store_id', $storeB->id)->where('slug', 'teh')->count());

        // sort_order is per store: both products are the first of their store.
        $this->assertSame(
            [1, 1],
            DB::table('products')->orderBy('id')->pluck('sort_order')->map(fn ($value) => (int) $value)->all()
        );
    }

    public function test_orders_of_another_store_cannot_be_read_or_changed(): void
    {
        $admin = $this->admin();
        $storeA = Store::findOrFail(Store::DEFAULT_ID);
        $storeB = $this->makeStore('Toko B', 'toko-b');
        $this->linkStore($admin, $storeA);

        $this->seedOrder($storeA->id, 'ORD-A-1');
        $bOrder = $this->seedOrder($storeB->id, 'ORD-B-1');

        $this->actAs($admin, $storeA->id);

        $this->getJson('/admin/orders')
            ->assertOk()
            ->assertJson(['count' => 1])
            ->assertJsonFragment(['code' => 'ORD-A-1'])
            ->assertJsonMissing(['code' => 'ORD-B-1']);

        $this->get('/admin/orders/table')
            ->assertOk()
            ->assertSee('ORD-A-1')
            ->assertDontSee('ORD-B-1');

        $this->getJson('/admin/orders/'.$bOrder)->assertNotFound();
        $this->patchJson('/admin/orders/'.$bOrder.'/status', ['status' => 'processing'])->assertNotFound();

        $this->assertDatabaseHas('orders', ['id' => $bOrder, 'status' => 'pending']);
    }

    public function test_order_export_only_contains_active_store_orders(): void
    {
        $admin = $this->admin();
        $storeA = Store::findOrFail(Store::DEFAULT_ID);
        $storeB = $this->makeStore('Toko B', 'toko-b');
        $this->linkStore($admin, $storeA);

        $this->seedOrder($storeA->id, 'ORD-A-1');
        $this->seedOrder($storeB->id, 'ORD-B-1');

        $csv = $this->actAs($admin, $storeA->id)
            ->get('/admin/orders/export')
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('ORD-A-1', $csv);
        $this->assertStringNotContainsString('ORD-B-1', $csv);
    }

    public function test_activity_and_system_logs_are_scoped_to_the_active_store(): void
    {
        $admin = $this->admin();
        $storeA = Store::findOrFail(Store::DEFAULT_ID);
        $storeB = $this->makeStore('Toko B', 'toko-b');
        $this->linkStore($admin, $storeA);

        foreach ([[$storeA->id, 'aksi-a', 'event.a'], [$storeB->id, 'aksi-b', 'event.b']] as [$storeId, $action, $event]) {
            DB::table('activity_logs')->insert([
                'store_id' => $storeId,
                'user_email' => 'admin@example.test',
                'action' => $action,
                'description' => $action,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('event_logs')->insert([
                'store_id' => $storeId,
                'event' => $event,
                'level' => 'info',
                'status' => 'success',
                'created_at' => now(),
            ]);
        }

        $this->actAs($admin, $storeA->id);

        $this->getJson('/admin/activity-log')
            ->assertOk()
            ->assertJsonCount(1, 'logs')
            ->assertJsonFragment(['action' => 'aksi-a'])
            ->assertJsonMissing(['action' => 'aksi-b']);

        // filter=event. ignores the http.request rows every dashboard call logs itself.
        $this->getJson('/admin/system-log?event=event.')
            ->assertOk()
            ->assertJsonCount(1, 'events')
            ->assertJsonFragment(['event' => 'event.a'])
            ->assertJsonMissing(['event' => 'event.b']);
    }

    public function test_settings_are_read_and_written_per_store(): void
    {
        $admin = $this->admin();
        $storeA = Store::findOrFail(Store::DEFAULT_ID);
        $storeB = $this->makeStore('Toko B', 'toko-b');
        $this->linkStore($admin, $storeA);
        $this->linkStore($admin, $storeB);

        $this->seedSetting($storeA->id, 'store_name', 'Toko A');
        $storeAName = Store::findOrFail($storeA->id)->name;

        $this->actAs($admin, $storeB->id)
            ->post('/admin/settings', [
                'delivery_fee' => 5000,
                'store_name' => 'Toko B Baru',
                'hero_heading' => 'Halo B',
                'hero_description' => 'Deskripsi B',
                'whatsapp' => '6281234567890',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('Toko B Baru', StoreSettings::value('store_name', $storeB->id));
        $this->assertSame('6281234567890', StoreSettings::value('whatsapp', $storeB->id));
        $this->assertSame('Toko A', StoreSettings::value('store_name', $storeA->id));
        $this->assertNull(StoreSettings::value('whatsapp', $storeA->id));

        $this->assertSame('Toko B Baru', Store::findOrFail($storeB->id)->name);
        $this->assertSame($storeAName, Store::findOrFail($storeA->id)->name);

        $this->actAs($admin, $storeB->id)
            ->get('/admin')
            ->assertOk()
            ->assertSee('value="6281234567890"', false);
    }

    public function test_backup_command_only_dumps_the_requested_store(): void
    {
        $admin = $this->admin();
        $storeA = Store::findOrFail(Store::DEFAULT_ID);
        $storeB = $this->makeStore('Toko B', 'toko-b');
        $this->linkStore($admin, $storeA);

        $this->seedProduct($storeA->id, 'Produk Unik A');
        $this->seedProduct($storeB->id, 'Produk Unik B');

        $pattern = storage_path('app/backups/backup-store'.$storeB->id.'-*.sql');
        $before = glob($pattern) ?: [];

        $this->artisan(BackupDatabase::class, ['--store' => $storeB->id])->assertExitCode(0);

        $created = array_values(array_diff(glob($pattern) ?: [], $before));
        $this->assertCount(1, $created);

        $sql = (string) file_get_contents($created[0]);

        try {
            $this->assertStringContainsString('Produk Unik B', $sql);
            $this->assertStringNotContainsString('Produk Unik A', $sql);
            $this->assertStringNotContainsString("'toko-default'", $sql);
        } finally {
            @unlink($created[0]);
        }
    }

    public function test_backup_files_of_other_stores_cannot_be_listed_or_downloaded(): void
    {
        $admin = $this->admin();
        $storeA = Store::findOrFail(Store::DEFAULT_ID);
        $this->linkStore($admin, $storeA);

        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $own = 'backup-store'.$storeA->id.'-1999-12-31_235959-'.Str::random(6).'.sql';
        $other = 'backup-store'.($storeA->id + 987654).'-1999-12-31_235959-'.Str::random(6).'.sql';
        file_put_contents($dir.'/'.$own, '-- own');
        file_put_contents($dir.'/'.$other, '-- other');

        try {
            $this->actAs($admin, $storeA->id);

            $this->getJson('/admin/backups')
                ->assertOk()
                ->assertJsonFragment(['name' => $own])
                ->assertJsonMissing(['name' => $other]);

            $this->get('/admin/backups/download/'.$other)->assertNotFound();
            $this->get('/admin/backups/download/lain.sql')->assertNotFound();
            $this->get('/admin/backups/download/'.str_replace('.sql', '.txt', $own))->assertNotFound();
            $this->get('/admin/backups/download/'.$own)->assertOk();
        } finally {
            @unlink($dir.'/'.$own);
            @unlink($dir.'/'.$other);
        }
    }

    public function test_admins_cannot_reach_stores_they_are_not_linked_to(): void
    {
        $owner = $this->admin('owner@example.test');
        $lonely = $this->admin('lonely@example.test');
        $storeA = Store::findOrFail(Store::DEFAULT_ID);
        $storeB = $this->makeStore('Toko B', 'toko-b');
        $this->linkStore($owner, $storeA);

        $this->seedProduct($storeA->id, 'Produk A');
        $this->seedProduct($storeB->id, 'Produk B');

        // Planting another store in the session does not switch to it.
        $this->actAs($owner, $storeB->id)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Produk A')
            ->assertDontSee('Produk B');

        // An account with no store at all is rejected instead of falling back.
        $this->actAs($lonely, $storeB->id)
            ->get('/admin')
            ->assertForbidden();
    }
}
