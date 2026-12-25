<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stores') && ! Schema::hasColumn('stores', 'show_on_landing')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->boolean('show_on_landing')->default(true)->after('active');
            });
        }

        if (Schema::hasTable('product_views') && ! Schema::hasColumn('product_views', 'store_id')) {
            Schema::table('product_views', function (Blueprint $table) {
                $table->unsignedBigInteger('store_id')->nullable()->after('id');
                $table->index(['store_id', 'view_date']);
            });

            if (DB::connection()->getDriverName() === 'mysql') {
                DB::statement('UPDATE `product_views` pv JOIN `products` p ON p.id = pv.product_id SET pv.store_id = p.store_id WHERE pv.store_id IS NULL');
                DB::statement('DELETE FROM `product_views` WHERE `store_id` IS NULL');
                DB::statement('ALTER TABLE `product_views` MODIFY `store_id` BIGINT UNSIGNED NOT NULL');
            } else {
                $rows = DB::table('product_views')->whereNull('store_id')->get(['id', 'product_id']);
                foreach ($rows as $row) {
                    $storeId = DB::table('products')->where('id', $row->product_id)->value('store_id');
                    if ($storeId !== null) {
                        DB::table('product_views')->where('id', $row->id)->update(['store_id' => $storeId]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('product_views') && Schema::hasColumn('product_views', 'store_id')) {
            Schema::table('product_views', function (Blueprint $table) {
                $table->dropIndex(['store_id', 'view_date']);
                $table->dropColumn('store_id');
            });
        }

        if (Schema::hasTable('stores') && Schema::hasColumn('stores', 'show_on_landing')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->dropColumn('show_on_landing');
            });
        }
    }
};
