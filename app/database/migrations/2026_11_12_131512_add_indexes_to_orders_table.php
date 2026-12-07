<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Composite index for status + date filtering (dashboard orders tab)
            $table->index(['status', 'created_at']);

            // Composite index for search by name/phone
            $table->index(['customer_name', 'phone']);

            // Index for code search
            $table->index('code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropIndex(['customer_name', 'phone']);
            $table->dropIndex('code');
        });
    }
};
