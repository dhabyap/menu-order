<?php

namespace App\Models;

use App\Notifications\AdminResetPasswordNotification;
use Illuminate\Auth\Passwords\CanResetPassword as CanResetPasswordTrait;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Admin user untuk dashboard pengelola.
 */
class Admin extends Authenticatable implements CanResetPassword
{
    use CanResetPasswordTrait, HasApiTokens, HasFactory, Notifiable;

    public const ROLE_OWNER = 'owner';

    public const ROLE_CASHIER = 'cashier';

    protected $table = 'admins';

    protected $attributes = [
        'role' => self::ROLE_OWNER,
    ];

    protected $fillable = [
        'store_id',
        'is_platform',
        'role',
        'email',
        'email_verified_at',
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
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'is_platform' => 'boolean',
    ];

    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function markEmailAsVerified(): bool
    {
        return $this->forceFill([
            'email_verified_at' => $this->freshTimestamp(),
        ])->save();
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Runs the whole platform instead of a single store.
     */
    public function isPlatformAdmin(): bool
    {
        return (bool) $this->is_platform;
    }

    public function isOwner(): bool
    {
        return $this->isPlatformAdmin() || ($this->role ?? self::ROLE_OWNER) === self::ROLE_OWNER;
    }

    public function isCashier(): bool
    {
        return ! $this->isPlatformAdmin() && $this->role === self::ROLE_CASHIER;
    }

    public function roleLabel(): string
    {
        if ($this->isPlatformAdmin()) {
            return 'Admin Platform';
        }

        return $this->isCashier() ? 'Kasir' : 'Pemilik';
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new AdminResetPasswordNotification($token));
    }
}
