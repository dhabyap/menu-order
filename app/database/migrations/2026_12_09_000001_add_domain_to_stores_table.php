<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional custom domain per store (e.g. kedai.example.com). When the
     * request Host matches, the store is resolved from the domain instead of
     * the /s/{slug} path.
     */
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('domain')->nullable()->unique()->after('slug');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropUnique(['domain']);
            $table->dropColumn('domain');
        });
    }
};
