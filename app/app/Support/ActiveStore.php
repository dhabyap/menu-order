<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves which store the current admin is working on.
 *
 * The selection lives in the session so every dashboard request (and every
 * Blade partial that reads store settings) sees the same tenant.
 */
class ActiveStore
{
    public const SESSION_KEY = 'active_store_id';

    /**
     * Id of the active store.
     *
     * Re-resolved on every call: one PHP process can serve several requests
     * (queue workers, tests) and the selection is session state.
     */
    public function id(): int
    {
        if (! $this->storesExist()) {
            return Store::DEFAULT_ID;
        }

        $admin = auth('admin')->user();
        $stored = request()->hasSession()
            ? (int) request()->session()->get(self::SESSION_KEY, 0)
            : 0;

        if ($stored > 0 && Store::whereKey($stored)->exists()) {
            if (! $admin || $this->canAccess($admin, $stored)) {
                return $stored;
            }
        }

        $accessible = $this->accessibleIds($admin);

        if ($accessible !== []) {
            return $accessible[0];
        }

        return (int) (Store::query()->orderBy('id')->value('id') ?? Store::DEFAULT_ID);
    }

    /**
     * The active store model, when the schema is available.
     */
    public function model(): ?Store
    {
        if (! $this->storesExist()) {
            return null;
        }

        return Store::find($this->id());
    }

    /**
     * Ids of every store the given admin may manage.
     *
     * @return array<int, int>
     */
    public function accessibleIds(?Admin $admin = null): array
    {
        if (! $this->storesExist()) {
            return [];
        }

        $admin ??= auth('admin')->user();

        if (! $admin) {
            return Store::query()->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        $ids = Store::query()
            ->where('owner_admin_id', $admin->id)
            ->orWhereHas('admins', fn ($query) => $query->where('admins.id', $admin->id))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Admins seeded before multi-store support have no pivot row. Only hand
        // them the default store while nobody at all has been linked yet, so an
        // unlinked admin cannot reach someone else's store.
        if ($ids === [] && $this->pivotIsEmpty()) {
            $fallback = Store::query()->orderBy('id')->value('id');

            return $fallback === null ? [] : [(int) $fallback];
        }

        return $ids;
    }

    public function canAccess(Admin $admin, int $storeId): bool
    {
        return in_array($storeId, $this->accessibleIds($admin), true);
    }

    /**
     * Make a store active for the rest of the session.
     */
    public function set(int $storeId): void
    {
        if (request()->hasSession()) {
            request()->session()->put(self::SESSION_KEY, $storeId);
        }
    }

    /**
     * Drop the selection (used after the session is invalidated).
     */
    public function forget(): void
    {
        if (request()->hasSession()) {
            request()->session()->forget(self::SESSION_KEY);
        }
    }

    private function storesExist(): bool
    {
        return Schema::hasTable('stores') && Schema::hasTable('admin_store');
    }

    /**
     * True when no admin has ever been linked to a store.
     */
    private function pivotIsEmpty(): bool
    {
        return ! DB::table('admin_store')->exists();
    }
}
