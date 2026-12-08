<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MultiStoreSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TENANT_TABLES = [
        'store_settings',
        'categories',
        'products',
        'orders',
        'product_views',
        'activity_logs',
        'event_logs',
    ];

    public function test_stores_and_admin_store_tables_exist(): void
    {
        $this->assertTrue(Schema::hasTable('stores'));
        $this->assertTrue(Schema::hasTable('admin_store'));

        foreach (['id', 'name', 'slug', 'owner_admin_id', 'is_active', 'created_at', 'updated_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('stores', $column), "stores missing {$column}");
        }

        foreach (['id', 'admin_id', 'store_id', 'role', 'created_at', 'updated_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('admin_store', $column), "admin_store missing {$column}");
        }
    }

    public function test_default_store_is_created_for_legacy_installations(): void
    {
        $store = DB::table('stores')->where('id', Store::DEFAULT_ID)->first();

        $this->assertNotNull($store);
        $this->assertTrue((bool) $store->is_active);
        $this->assertSame('toko-default', $store->slug);
    }

    public function test_tenant_tables_have_indexed_store_id(): void
    {
        foreach (self::TENANT_TABLES as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'store_id'), "{$table} missing store_id");

            $indexes = collect(Schema::getIndexes($table))
                ->filter(fn (array $index) => $index['columns'] === ['store_id']);

            $this->assertNotEmpty($indexes, "{$table}.store_id is not indexed");
        }
    }

    public function test_store_settings_is_unique_per_store_and_key(): void
    {
        DB::table('store_settings')->insert([
            'store_id' => Store::DEFAULT_ID,
            'key' => 'store_name',
            'value' => 'Kedai Satu',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $secondStoreId = DB::table('stores')->insertGetId([
            'name' => 'Kedai Dua',
            'slug' => 'kedai-dua',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Same key in a different store is allowed.
        DB::table('store_settings')->insert([
            'store_id' => $secondStoreId,
            'key' => 'store_name',
            'value' => 'Kedai Dua',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(2, DB::table('store_settings')->where('key', 'store_name')->count());
        $this->assertSame('Kedai Satu', DB::table('store_settings')
            ->where('store_id', Store::DEFAULT_ID)->where('key', 'store_name')->value('value'));

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('store_settings')->insert([
            'store_id' => Store::DEFAULT_ID,
            'key' => 'store_name',
            'value' => 'Duplikat',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_catalog_uniqueness_is_scoped_per_store(): void
    {
        $secondStoreId = DB::table('stores')->insertGetId([
            'name' => 'Kedai Dua',
            'slug' => 'kedai-dua',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([Store::DEFAULT_ID, $secondStoreId] as $storeId) {
            DB::table('categories')->insert([
                'store_id' => $storeId,
                'name' => 'Teh',
                'slug' => 'teh',
                'sort_order' => 0,
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('products')->insert([
                'store_id' => $storeId,
                'name' => 'Teh Melati',
                'prototype_id' => 'proto-1',
                'price' => 12000,
                'available' => true,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->assertSame(2, DB::table('categories')->where('name', 'Teh')->count());
        $this->assertSame(2, DB::table('products')->where('prototype_id', 'proto-1')->count());
    }

    public function test_legacy_writes_without_store_id_land_in_default_store(): void
    {
        // Existing code paths insert rows without store_id; they must keep
        // working during the transition and be attributed to store 1.
        DB::table('categories')->insert([
            'name' => 'Kopi',
            'slug' => 'kopi',
            'sort_order' => 0,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(Store::DEFAULT_ID, (int) DB::table('categories')->where('slug', 'kopi')->value('store_id'));
    }

    public function test_backfill_links_default_store_to_first_admin(): void
    {
        $admin = Admin::create([
            'email' => 'owner@example.test',
            'password' => 'secret-password',
        ]);

        // Re-run the backfill migration logic against a fresh admin.
        (require database_path('migrations/2026_12_08_000003_backfill_default_store.php'))->up();

        $this->assertDatabaseHas('admin_store', [
            'admin_id' => $admin->id,
            'store_id' => Store::DEFAULT_ID,
            'role' => 'owner',
        ]);

        $this->assertSame($admin->id, (int) DB::table('stores')
            ->where('id', Store::DEFAULT_ID)->value('owner_admin_id'));
    }
}
