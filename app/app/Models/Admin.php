<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Admin user untuk dashboard pengelola.
 */
class Admin extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'admins';

    protected $fillable = [
        'email',
        'password',
        'last_login_at',
        'remember_token',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'password' => 'hashed',
        'last_login_at' => 'datetime',
    ];

    /**
     * Toko yang boleh dikelola admin ini.
     */
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class, 'admin_store')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Toko yang dimiliki admin ini.
     */
    public function ownedStores(): HasMany
    {
        return $this->hasMany(Store::class, 'owner_admin_id');
    }
}
