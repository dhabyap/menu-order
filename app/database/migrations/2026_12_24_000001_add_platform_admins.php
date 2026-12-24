<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the role above the stores: a platform admin has no store of their own
 * and manages all of them. The account that ran the single store so far gets
 * that role. Guarded step by step, like add_stores.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('admins', 'is_platform')) {
            Schema::table('admins', function (Blueprint $table) {
                $table->boolean('is_platform')->default(false)->after('store_id');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `admins` MODIFY `store_id` BIGINT UNSIGNED NULL');
        }

        if (! DB::table('admins')->where('is_platform', true)->exists()) {
            $first = DB::table('admins')->min('id');
            DB::table('admins')->where('id', $first)->update(['is_platform' => true, 'store_id' => null]);
        }

        if (! Schema::hasTable('store_applications')) {
            Schema::create('store_applications', function (Blueprint $table) {
                $table->id();
                $table->string('store_name', 120);
                $table->string('owner_name', 120);
                $table->string('whatsapp', 20);
                $table->string('note', 500)->nullable();
                $table->string('status', 20)->default('new')->index();
                $table->unsignedBigInteger('store_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('store_applications');
        DB::table('admins')->whereNull('store_id')->update(['store_id' => DB::table('stores')->min('id')]);
        Schema::table('admins', fn (Blueprint $table) => $table->dropColumn('is_platform'));

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `admins` MODIFY `store_id` BIGINT UNSIGNED NOT NULL');
        }
    }
};
