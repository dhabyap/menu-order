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
        'custom_domain',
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

    public static function resolveFromHost(string $host): ?self
    {
        $normalized = strtolower(trim($host));
        if ($normalized === '') {
            return null;
        }

        $byCustomDomain = static::query()
            ->where('active', true)
            ->where('custom_domain', $normalized)
            ->first();

        if ($byCustomDomain) {
            return $byCustomDomain;
        }

        $platformDomain = strtolower(trim((string) config('platform.domain')));
        if ($platformDomain !== '' && str_ends_with($normalized, '.'.$platformDomain)) {
            $sub = substr($normalized, 0, -strlen('.'.$platformDomain));
            if ($sub !== '' && ! in_array($sub, self::RESERVED_SLUGS, true) && preg_match('/^'.self::SLUG_PATTERN.'$/D', $sub)) {
                return static::query()->where('active', true)->where('slug', $sub)->first();
            }
        }

        return null;
    }

    public function url(string $path = ''): string
    {
        if (is_string($this->custom_domain) && $this->custom_domain !== '') {
            return 'https://'.$this->custom_domain.$path;
        }

        return url('/'.$this->slug.$path);
    }
}
