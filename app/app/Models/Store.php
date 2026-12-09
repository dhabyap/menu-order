<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Toko (tenant) yang memiliki katalog, pengaturan, dan pesanannya sendiri.
 */
class Store extends Model
{
    use HasFactory;

    public const DEFAULT_ID = 1;

    protected $table = 'stores';

    protected $fillable = [
        'name',
        'slug',
        'domain',
        'owner_admin_id',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Admin pemilik toko.
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'owner_admin_id');
    }

    /**
     * Admin yang boleh mengelola toko ini.
     */
    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(Admin::class, 'admin_store')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Scope: hanya toko aktif.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
