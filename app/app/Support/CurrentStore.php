<?php

namespace App\Support;

use App\Models\Store;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The store this request works for. Set by middleware from the address (shop
 * pages) or from the signed-in admin (dashboard).
 *
 * All access to store data goes through here. Without a store it throws, so a
 * forgotten middleware shows up as an error and never as another shop's data.
 */
class CurrentStore
{
    private ?Store $store = null;

    public static function set(?Store $store): void
    {
        app(self::class)->store = $store;
    }

    public static function check(): ?Store
    {
        return app(self::class)->store;
    }

    public static function get(): Store
    {
        return self::check() ?? throw new LogicException('Toko untuk permintaan ini belum ditentukan.');
    }

    public static function id(): int
    {
        return (int) self::get()->id;
    }

    public static function url(string $path = ''): string
    {
        return self::get()->url($path);
    }

    /** Rows of a store-owned table that belong to the current store. */
    public static function table(string $table): Builder
    {
        return DB::table($table)->where("{$table}.store_id", self::id());
    }

    /** @return Collection<string, ?string> */
    public static function settings(): Collection
    {
        return self::table('store_settings')->pluck('value', 'key');
    }

    public static function setting(string $key): ?string
    {
        return self::table('store_settings')->where('key', $key)->value('value');
    }

    public static function putSetting(string $key, mixed $value): void
    {
        DB::table('store_settings')->updateOrInsert(
            ['store_id' => self::id(), 'key' => $key],
            ['value' => $value, 'updated_at' => now(), 'created_at' => now()],
        );
    }

    /**
     * STORE_WHATSAPP predates multi-store and is the first shop's number. For
     * any other shop it would send customers' orders to the wrong owner.
     */
    public static function fallbackWhatsApp(): string
    {
        return Store::default()?->is(self::get()) ? trim((string) config('store.whatsapp', '')) : '';
    }
}
