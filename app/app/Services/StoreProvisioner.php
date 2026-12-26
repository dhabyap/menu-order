<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Store;
use App\Support\CurrentStore;
use App\Support\StoreTheme;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Creates stores and their admin accounts, for the panel and the command line.
 */
class StoreProvisioner
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'slug' => self::slugRules(),
            'name' => ['required', 'string', 'max:120'],
            'email' => self::emailRules(),
            'whatsapp' => ['nullable', 'regex:/^62[1-9][0-9]{7,12}$/D'],
        ];
    }

    /** @return array<int, mixed> */
    public static function slugRules(?Store $ignore = null): array
    {
        return ['required', 'string', 'max:60', 'regex:/^'.Store::SLUG_PATTERN.'$/D', Rule::notIn(Store::RESERVED_SLUGS), Rule::unique('stores', 'slug')->ignore($ignore?->id)];
    }

    /** @return array<int, mixed> */
    public static function emailRules(): array
    {
        return ['required', 'email', 'max:255', Rule::unique('admins', 'email')];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'slug.required' => 'Alamat toko wajib diisi.',
            'slug.regex' => 'Alamat toko hanya boleh huruf kecil, angka, dan tanda hubung.',
            'slug.not_in' => 'Alamat toko ini dipakai oleh sistem.',
            'slug.unique' => 'Alamat toko ini sudah dipakai.',
            'name.required' => 'Nama toko wajib diisi.',
            'email.required' => 'Email admin wajib diisi.',
            'email.email' => 'Email tidak valid.',
            'email.unique' => 'Email ini sudah dipakai admin lain.',
            'whatsapp.regex' => 'Nomor WhatsApp ditulis seperti 6281234567890.',
        ];
    }

    /**
     * @param  array{slug: string, name: string, email: string, whatsapp?: ?string}  $data
     * @return array{0: Store, 1: string} the store and the admin's password
     */
    public function create(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $store = Store::create(['slug' => $data['slug'], 'name' => $data['name'], 'active' => true]);
            $password = $this->addAdmin($store, $data['email']);

            $this->seedStoreSettings($store, $data['name'], $data['whatsapp'] ?? '');

            return [$store, $password];
        });
    }

    /**
     * Self-service store registration with owner-chosen password.
     *
     * @param  array{slug: string, name: string, email: string, password: string, whatsapp?: ?string, preset?: ?string}  $data
     * @return array{0: Store, 1: Admin}
     */
    public function register(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $store = Store::create([
                'slug' => $data['slug'],
                'name' => $data['name'],
                'active' => true,
                'show_on_landing' => true,
            ]);

            $admin = Admin::create([
                'store_id' => $store->id,
                'email' => $data['email'],
                'password' => $data['password'],
                'last_login_at' => now(),
            ]);

            $preset = StoreTheme::preset($data['preset'] ?? null);
            $this->seedStoreSettings($store, $data['name'], $data['whatsapp'] ?? '', $preset);

            return [$store, $admin];
        });
    }

    /** @param  array<string, string>|null  $preset */
    private function seedStoreSettings(Store $store, string $name, string $whatsapp, ?array $preset = null): void
    {
        $previous = CurrentStore::check();
        CurrentStore::set($store);
        CurrentStore::putSetting('store_name', $name);
        CurrentStore::putSetting('whatsapp', $whatsapp);

        if ($preset !== null) {
            CurrentStore::putSetting('theme', $preset['theme']);
            CurrentStore::putSetting('brand_color', $preset['brand_color']);
            CurrentStore::putSetting('accent_color', $preset['accent_color']);
            CurrentStore::putSetting('hero_heading', $preset['hero_heading']);
            CurrentStore::putSetting('hero_description', $preset['hero_description']);
        }

        CurrentStore::set($previous);
    }

    public function addAdmin(Store $store, string $email, string $role = Admin::ROLE_OWNER): string
    {
        $password = $this->newPassword();
        Admin::create([
            'store_id' => $store->id,
            'role' => in_array($role, [Admin::ROLE_OWNER, Admin::ROLE_CASHIER], true) ? $role : Admin::ROLE_OWNER,
            'email' => $email,
            'password' => $password,
        ]);

        return $password;
    }

    public function resetPassword(Admin $admin): string
    {
        $password = $this->newPassword();
        // A new remember token signs out devices that used "ingat saya".
        $admin->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();

        return $password;
    }

    private function newPassword(): string
    {
        return Str::password(16, symbols: false);
    }
}
