<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One tenant: a shop with its own catalogue, orders, settings and admins.
 */
class Store extends Model
{
    /** First path segments the application itself needs. */
    public const RESERVED_SLUGS = [
        'admin', 'api', 'track', 'checkout', 'storage', 'assets', 'css', 'fonts', 'js', 'images', 'img',
        'login', 'logout', 'register', 'daftar', 'masuk', 'dashboard', 'sanctum', 'public', 'www',
        'platform', 'akun', 'harga', 'bantuan', 'tentang', 'demo',
    ];

    public const SLUG_PATTERN = '[a-z0-9]+(?:-[a-z0-9]+)*';

    protected $fillable = ['slug', 'name', 'active'];

    protected $casts = ['active' => 'boolean'];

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
