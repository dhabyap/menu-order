<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // SHA-256 of the plain token: used to look an order up by link.
            $table->string('tracking_token_hash', 64)->nullable()->unique()->after('code');
            // Encrypted copy so an idempotent retry can return the same link
            // again. A database-only leak does not reveal tracking links
            // because decryption needs APP_KEY.
            $table->text('tracking_token_encrypted')->nullable()->after('tracking_token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['tracking_token_hash', 'tracking_token_encrypted']);
        });
    }
};
