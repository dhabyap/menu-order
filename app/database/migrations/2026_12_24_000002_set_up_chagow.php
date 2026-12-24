<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gives the first real store its own login and its colours, so a deploy only
 * needs "php artisan migrate". Does nothing on installations without Chagow
 * and never overwrites a choice that was already saved.
 */
return new class extends Migration
{
    private const EMAIL = 'chagow@abysoft.my.id';

    /** Hash of a random 18 character password that is not in the repository. */
    private const PASSWORD_HASH = '$2y$12$NFRAo49HL8cZO4IYzzUA3OVNM1PRRY.M66DVJSWQ9GLK/zJmqzg/q';

    public function up(): void
    {
        $storeId = DB::table('stores')->where('slug', 'chagow')->value('id');

        if (! $storeId) {
            return;
        }

        $stamps = ['created_at' => now(), 'updated_at' => now()];

        foreach (['theme' => 'ceria', 'brand_color' => '#3b1b14', 'accent_color' => '#fbb731'] as $key => $value) {
            DB::table('store_settings')->insertOrIgnore(['store_id' => $storeId, 'key' => $key, 'value' => $value] + $stamps);
        }

        DB::table('admins')->insertOrIgnore([
            'store_id' => $storeId,
            'is_platform' => false,
            'email' => self::EMAIL,
            'password' => self::PASSWORD_HASH,
        ] + $stamps);
    }

    public function down(): void
    {
        // The account may be in use by now; removing it is a manual decision.
    }
};
