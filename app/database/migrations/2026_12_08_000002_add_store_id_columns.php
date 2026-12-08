<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Attach tenant ownership to every catalog/order/log table.
     *
     * `store_id` defaults to 1 (the default store) so existing code that does
     * not know about stores yet keeps writing and reading rows unchanged.
     */
    public function up(): void
    {
        $this->rebuildStoreSettings();

        $this->dropUniqueIfExists('categories', 'categories_name_unique');
        $this->dropUniqueIfExists('categories', 'categories_slug_unique');
        $this->dropUniqueIfExists('products', 'products_prototype_id_unique');

        Schema::table('categories', function (Blueprint $table) {
            $table->unsignedBigInteger('store_id')->default(1)->after('id');
            $table->index('store_id');
            $table->unique(['store_id', 'name']);
            $table->unique(['store_id', 'slug']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('store_id')->default(1)->after('id');
            $table->index('store_id');
            $table->unique(['store_id', 'prototype_id']);
        });

        foreach (['orders', 'product_views', 'activity_logs', 'event_logs'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->unsignedBigInteger('store_id')->default(1)->after('id');
                $table->index('store_id');
            });
        }
    }

    public function down(): void
    {
        foreach (['event_logs', 'activity_logs', 'product_views', 'orders', 'products', 'categories'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropIndex(['store_id']);
                $table->dropColumn('store_id');
            });
        }

        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['store_id', 'name']);
            $table->dropUnique(['store_id', 'slug']);
            $table->unique('name');
            $table->unique('slug');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['store_id', 'prototype_id']);
            $table->unique('prototype_id');
        });

        $this->rebuildStoreSettingsGlobal();
    }

    /**
     * store_settings is keyed by `key` alone. Multi-store needs one row per
     * (store, key), so the table is rebuilt with a surrogate id and a
     * composite unique index instead of a primary key on `key`.
     */
    private function rebuildStoreSettings(): void
    {
        if (! Schema::hasTable('store_settings') || Schema::hasColumn('store_settings', 'store_id')) {
            return;
        }

        $legacy = DB::table('store_settings')->get();

        Schema::create('store_settings_tmp', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id')->default(1);
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();

            $table->index('store_id');
            $table->unique(['store_id', 'key']);
        });

        foreach ($legacy as $row) {
            DB::table('store_settings_tmp')->insert([
                'store_id' => 1,
                'key' => $row->key,
                'value' => $row->value,
                'created_at' => $row->created_at ?? now(),
                'updated_at' => $row->updated_at ?? now(),
            ]);
        }

        Schema::drop('store_settings');
        Schema::rename('store_settings_tmp', 'store_settings');

        // Index names follow the temp table; recreate them so migrations and
        // future rollbacks see the expected store_settings_* names.
        try {
            Schema::table('store_settings', function (Blueprint $table) {
                $table->dropUnique('store_settings_tmp_store_id_key_unique');
                $table->dropIndex('store_settings_tmp_store_id_index');
            });
            Schema::table('store_settings', function (Blueprint $table) {
                $table->index('store_id');
                $table->unique(['store_id', 'key']);
            });
        } catch (\Throwable) {
            // Index names already normalized (fresh database).
        }
    }

    /**
     * Restore the single-store shape of store_settings.
     */
    private function rebuildStoreSettingsGlobal(): void
    {
        $rows = DB::table('store_settings')->where('store_id', 1)->get();

        Schema::create('store_settings_global', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        foreach ($rows as $row) {
            DB::table('store_settings_global')->insert([
                'key' => $row->key,
                'value' => $row->value,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
        }

        Schema::drop('store_settings');
        Schema::rename('store_settings_global', 'store_settings');
    }

    private function dropUniqueIfExists(string $table, string $index): void
    {
        try {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropUnique($index));
        } catch (\Throwable) {
            // Index already absent (fresh database or manual cleanup).
        }
    }
};
