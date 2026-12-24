<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Turns the single-store database into a multi-store one. Everything that
 * already exists becomes the property of the first store.
 *
 * MySQL cannot roll back schema changes, so every step is guarded: after an
 * interrupted run the migration can simply be started again.
 */
return new class extends Migration
{
    /** Tables whose rows always belong to exactly one store. */
    private const OWNED = ['categories', 'products', 'orders', 'admins'];

    /** Log rows may also come from the platform itself (login page, cron). */
    private const LOGS = ['activity_logs', 'event_logs'];

    public function up(): void
    {
        if (! Schema::hasTable('stores')) {
            Schema::create('stores', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 60)->unique();
                $table->string('name', 120);
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        $storeId = DB::table('stores')->min('id') ?? $this->createFirstStore();

        foreach ([...self::OWNED, ...self::LOGS] as $name) {
            if (! Schema::hasColumn($name, 'store_id')) {
                Schema::table($name, function (Blueprint $table) use ($name) {
                    $table->unsignedBigInteger('store_id')->nullable()->after('id');
                    $table->index($name === 'admins' ? ['store_id'] : ['store_id', 'created_at']);
                });
            }

            DB::table($name)->whereNull('store_id')->update(['store_id' => $storeId]);
        }

        // SQLite (local and tests) cannot tighten an existing column. There a
        // row without a store is invisible to every store instead of rejected.
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::OWNED as $name) {
                DB::statement("ALTER TABLE `{$name}` MODIFY `store_id` BIGINT UNSIGNED NOT NULL");
            }
        }

        // Two stores may both have a category called "Minuman".
        $this->swapCategoryIndexes();
        $this->rebuildSettings($storeId);
    }

    public function down(): void
    {
        if (DB::table('stores')->count() > 1) {
            throw new RuntimeException('Ada lebih dari satu toko. Migrasi ini tidak bisa dibatalkan tanpa mencampur data toko.');
        }

        Schema::create('store_settings_old', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        DB::table('store_settings_old')->insertUsing(
            ['key', 'value', 'created_at', 'updated_at'],
            DB::table('store_settings')->select('key', 'value', 'created_at', 'updated_at'),
        );
        Schema::drop('store_settings');
        Schema::rename('store_settings_old', 'store_settings');

        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique('categories_store_name_unique');
            $table->dropUnique('categories_store_slug_unique');
            $table->unique('name');
            $table->unique('slug');
        });

        foreach ([...self::OWNED, ...self::LOGS] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropIndex($name === 'admins' ? ['store_id'] : ['store_id', 'created_at']);
            });
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('store_id'));
        }

        Schema::drop('stores');
    }

    private function createFirstStore(): int
    {
        $name = trim((string) DB::table('store_settings')->where('key', 'store_name')->value('value')) ?: 'Toko';

        return DB::table('stores')->insertGetId([
            'slug' => Str::limit(Str::slug($name), 60, '') ?: 'toko',
            'name' => Str::limit($name, 120, ''),
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function swapCategoryIndexes(): void
    {
        $has = fn (string $index) => DB::connection()->getDriverName() === 'mysql'
            ? DB::select('SHOW INDEX FROM `categories` WHERE Key_name = ?', [$index]) !== []
            : DB::select("SELECT 1 FROM sqlite_master WHERE type = 'index' AND name = ?", [$index]) !== [];

        foreach (['name', 'slug'] as $column) {
            if (! $has("categories_store_{$column}_unique")) {
                Schema::table('categories', fn (Blueprint $table) => $table->unique(['store_id', $column], "categories_store_{$column}_unique"));
            }
            if ($has("categories_{$column}_unique")) {
                Schema::table('categories', fn (Blueprint $table) => $table->dropUnique("categories_{$column}_unique"));
            }
        }
    }

    /**
     * The primary key changes from (key) to (store_id, key). The copy is
     * complete before the original goes away.
     */
    private function rebuildSettings(int $storeId): void
    {
        if (Schema::hasTable('store_settings') && ! Schema::hasColumn('store_settings', 'store_id')) {
            Schema::dropIfExists('store_settings_new');
            Schema::create('store_settings_new', function (Blueprint $table) {
                $table->unsignedBigInteger('store_id');
                $table->string('key');
                $table->text('value')->nullable();
                $table->timestamps();
                $table->primary(['store_id', 'key']);
            });
            DB::table('store_settings_new')->insertUsing(
                ['store_id', 'key', 'value', 'created_at', 'updated_at'],
                DB::table('store_settings')->selectRaw('? as store_id, `key`, `value`, created_at, updated_at', [$storeId]),
            );
            Schema::drop('store_settings');
        }

        if (! Schema::hasTable('store_settings')) {
            Schema::rename('store_settings_new', 'store_settings');
        }
    }
};
