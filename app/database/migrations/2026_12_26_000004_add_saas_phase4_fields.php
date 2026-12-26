<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admins') && ! Schema::hasColumn('admins', 'role')) {
            Schema::table('admins', function (Blueprint $table) {
                $table->string('role', 20)->default('owner')->after('is_platform');
            });
        }

        if (Schema::hasTable('stores') && ! Schema::hasColumn('stores', 'custom_domain')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->string('custom_domain', 120)->nullable()->unique()->after('slug');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stores') && Schema::hasColumn('stores', 'custom_domain')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->dropUnique(['custom_domain']);
                $table->dropColumn('custom_domain');
            });
        }

        if (Schema::hasTable('admins') && Schema::hasColumn('admins', 'role')) {
            Schema::table('admins', function (Blueprint $table) {
                $table->dropColumn('role');
            });
        }
    }
};
