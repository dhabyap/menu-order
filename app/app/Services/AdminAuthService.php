<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Store;
use Illuminate\Support\Facades\Hash;

/**
 * Authenticates the store admin against:
 * 1. admins table (preferred) with hashed passwords
 * 2. Environment variables ADMIN_EMAIL / ADMIN_PASSWORD (legacy fallback)
 */
class AdminAuthService
{
    /**
     * Attempt to authenticate the admin using admins table first,
     * then fall back to environment variables.
     */
    public function attempt(string $email, string $password, bool $remember = false): bool
    {
        // Try database-based auth first
        if ($this->authenticateFromDatabase($email, $password, $remember)) {
            return true;
        }

        // Fall back to environment-based auth (legacy)
        if ($this->authenticateFromEnv($email, $password, $remember)) {
            return true;
        }

        return false;
    }

    /**
     * Authenticate against the admins table.
     */
    protected function authenticateFromDatabase(string $email, string $password, bool $remember): bool
    {
        $admin = Admin::where('email', $email)->first();

        if (! $admin) {
            return false;
        }

        if (! Hash::check($password, $admin->password) || ! ($admin->isPlatformAdmin() || $admin->store?->active)) {
            return false;
        }

        auth()->guard('admin')->login($admin, $remember);
        $admin->update(['last_login_at' => now()]);

        return true;
    }

    /**
     * Authenticate against environment variables (legacy).
     */
    protected function authenticateFromEnv(string $email, string $password, bool $remember): bool
    {
        $expectedEmail = (string) config('admin.email');
        $expectedPassword = (string) config('admin.password');

        if ($expectedEmail === '' || $expectedPassword === '') {
            return false;
        }

        $passwordMatches = Hash::isHashed($expectedPassword)
            ? Hash::check($password, $expectedPassword)
            : hash_equals($expectedPassword, $password);

        $emailMatches = hash_equals(strtolower($expectedEmail), strtolower($email));

        if (! $emailMatches || ! $passwordMatches) {
            return false;
        }

        // Find or create admin in database (for session anchor)
        $admin = Admin::where('email', $expectedEmail)->first();
        if (! $admin) {
            $admin = Admin::create([
                'is_platform' => true,
                'email' => $expectedEmail,
                'password' => $expectedPassword,
            ]);
        }

        auth()->guard('admin')->login($admin, $remember);
        $admin->update(['last_login_at' => now()]);

        return true;
    }

    /**
     * Create a new admin user.
     */
    public function createAdmin(Store $store, string $email, string $password): Admin
    {
        return Admin::create([
            'store_id' => $store->id,
            'email' => $email,
            'password' => $password, // Will be hashed by model's cast
        ]);
    }

    /**
     * Update admin password.
     */
    public function updatePassword(Admin $admin, string $newPassword): void
    {
        $admin->update(['password' => $newPassword]);
    }
}
