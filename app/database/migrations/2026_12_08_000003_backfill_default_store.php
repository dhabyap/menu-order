<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Make sure every pre-existing row points at the default store and that
     * the default store is linked to an owner admin when one exists.
     */
    public function up(): void
    {
        if (! Schema::hasTable('stores')) {
            return;
        }

        $storeId = DB::table('stores')->where('id', 1)->exists()
            ? 1
            : DB::table('stores')->orderBy('id')->value('id');

        if (! $storeId) {
            return;
        }

        foreach ($this->tables() as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'store_id')) {
                DB::table($table)->whereNull('store_id')->update(['store_id' => $storeId]);
            }
        }

        if (Schema::hasTable('admins') && Schema::hasTable('admin_store')) {
            $adminId = DB::table('admins')->orderBy('id')->value('id');

            if ($adminId && ! DB::table('admin_store')->where('admin_id', $adminId)->where('store_id', $storeId)->exists()) {
                DB::table('admin_store')->insert([
                    'admin_id' => $adminId,
                    'store_id' => $storeId,
                    'role' => 'owner',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('stores')->where('id', $storeId)->update(['owner_admin_id' => $adminId]);
            }
        }
    }

    public function down(): void
    {
        // Data backfill is intentionally irreversible: dropping tenant links
        // would silently merge rows from different stores.
    }

    /**
     * @return array<int, string>
     */
    private function tables(): array
    {
        return [
            'store_settings',
            'categories',
            'products',
            'orders',
            'product_views',
            'activity_logs',
            'event_logs',
        ];
    }
};
