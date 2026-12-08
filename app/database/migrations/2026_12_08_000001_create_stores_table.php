<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Multi-store foundation: a store owns its catalog, settings, and orders.
     *
     * The default store is created with an explicit id of 1 so that every
     * legacy table can default its `store_id` column to 1 and keep working
     * unchanged until per-store isolation lands (F-066/F-067).
     */
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedBigInteger('owner_admin_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('owner_admin_id');
            $table->index('is_active');
        });

        Schema::create('admin_store', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->unsignedBigInteger('store_id');
            $table->string('role', 16)->default('staff');
            $table->timestamps();

            $table->unique(['admin_id', 'store_id']);
            $table->index('store_id');
        });

        if (DB::table('stores')->where('id', 1)->exists()) {
            return;
        }

        $name = Schema::hasTable('store_settings')
            ? (DB::table('store_settings')->where('key', 'store_name')->value('value') ?: 'Toko Default')
            : 'Toko Default';

        DB::table('stores')->insert([
            'id' => 1,
            'name' => $name,
            'slug' => Str::slug($name) ?: 'toko-default',
            'owner_admin_id' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_store');
        Schema::dropIfExists('stores');
    }
};
