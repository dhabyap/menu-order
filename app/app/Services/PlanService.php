<?php

namespace App\Services;

use App\Models\Store;
use Illuminate\Support\Facades\DB;

/**
 * Resolves a store's active plan, trial state, and feature/quota limits.
 */
class PlanService
{
    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        return config('plans', []);
    }

    /** @return array<string, mixed> */
    public function find(string $id): array
    {
        foreach ($this->all() as $plan) {
            if ($plan['id'] === $id) {
                return $plan;
            }
        }

        return $this->all()[0];
    }

    public function inTrial(Store $store): bool
    {
        if (($store->plan ?? 'starter') !== 'starter') {
            return false;
        }

        return $store->trial_ends_at !== null && $store->trial_ends_at->isFuture();
    }

    public function trialDaysLeft(Store $store): int
    {
        if (! $this->inTrial($store) || $store->trial_ends_at === null) {
            return 0;
        }

        return max(1, (int) now()->diffInDays($store->trial_ends_at, false) + 1);
    }

    public function hasActiveSubscription(Store $store): bool
    {
        $plan = $store->plan ?? 'starter';
        if ($plan === 'starter') {
            return false;
        }

        // Null subscription_ends_at means granted permanently / manually by platform.
        return $store->subscription_ends_at === null || $store->subscription_ends_at->isFuture();
    }

    /**
     * Effective plan ID used for quota and capability checks.
     */
    public function effectivePlan(Store $store): string
    {
        if ($this->hasActiveSubscription($store)) {
            return (string) $store->plan;
        }

        if ($this->inTrial($store)) {
            return 'pro';
        }

        return 'starter';
    }

    /** @return array<string, mixed> */
    public function limits(Store $store): array
    {
        return $this->find($this->effectivePlan($store))['limits'] ?? [];
    }

    public function can(Store $store, string $capability): bool
    {
        return (bool) ($this->limits($store)[$capability] ?? false);
    }

    public function canUseTheme(Store $store, string $theme): bool
    {
        $allowed = $this->limits($store)['themes'] ?? ['ceria'];

        return in_array($theme, $allowed, true);
    }

    public function productLimit(Store $store): ?int
    {
        $limit = $this->limits($store)['max_products'] ?? null;

        return $limit === null ? null : (int) $limit;
    }

    public function productCount(Store $store): int
    {
        return DB::table('products')->where('store_id', $store->id)->count();
    }

    public function canAddProduct(Store $store): bool
    {
        $limit = $this->productLimit($store);

        return $limit === null || $this->productCount($store) < $limit;
    }

    public function maxAdmins(Store $store): int
    {
        return (int) ($this->limits($store)['max_admins'] ?? 1);
    }

    public function statusLabel(Store $store): string
    {
        if ($this->hasActiveSubscription($store)) {
            return $this->find((string) $store->plan)['name'];
        }

        if ($this->inTrial($store)) {
            return 'Pro Trial ('.$this->trialDaysLeft($store).' hari)';
        }

        return 'Starter';
    }
}
