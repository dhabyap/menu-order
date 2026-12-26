<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One tenant: a shop with its own catalogue, orders, settings and admins.
 */
class Store extends Model
{
    /** First path segments the application itself needs. */
    public const RESERVED_SLUGS = [
        'admin', 'api', 'track', 'checkout', 'storage', 'assets', 'css', 'fonts', 'js', 'images', 'img',
        'login', 'logout', 'register', 'daftar', 'masuk', 'dashboard', 'sanctum', 'public', 'www',
        'platform', 'akun', 'harga', 'bantuan', 'tentang', 'demo', 'syarat-ketentuan', 'kebijakan-privasi',
    ];

    public const SLUG_PATTERN = '[a-z0-9]+(?:-[a-z0-9]+)*';

    protected $attributes = [
        'plan' => 'starter',
    ];

    protected $fillable = [
        'slug',
        'name',
        'active',
        'show_on_landing',
        'plan',
        'trial_ends_at',
        'subscription_ends_at',
    ];

    protected $casts = [
        'active' => 'boolean',
        'show_on_landing' => 'boolean',
        'trial_ends_at' => 'datetime',
        'subscription_ends_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Store $store): void {
            if (! array_key_exists('trial_ends_at', $store->getAttributes()) && ($store->plan ?? 'starter') === 'starter') {
                $store->trial_ends_at = now()->addDays((int) config('platform.trial_days', 14));
            }
        });
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(StoreSubscription::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(StoreInvoice::class);
    }

    /**
     * The store behind addresses that predate multi-store: "/", old tracking
     * links and /api/* calls from tabs that were open during the upgrade.
     */
    public static function default(): ?self
    {
        $slug = config('store.default_slug');

        return static::query()
            ->where('active', true)
            ->when($slug, fn ($query) => $query->where('slug', $slug))
            ->orderBy('id')
            ->first();
    }

    public function url(string $path = ''): string
    {
        return url('/'.$this->slug.$path);
    }
}
