<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aligns the tracking-token columns on databases that were created before the
 * final design was settled.
 *
 * Final design: `tracking_token_hash` (lookup) + `tracking_token_encrypted`
 * (re-display on an idempotent retry). The earlier draft used a plaintext
 * `tracking_token_plain` column, which is removed here.
 *
 * Every step is guarded so the migration is safe to run on a database built
 * from the current migrations (where the columns already match).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('orders', 'tracking_token_plain')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('tracking_token_plain');
            });
        }

        if (! Schema::hasColumn('orders', 'tracking_token_encrypted')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->text('tracking_token_encrypted')->nullable()->after('tracking_token_hash');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'tracking_token_encrypted')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('tracking_token_encrypted');
            });
        }
    }
};
