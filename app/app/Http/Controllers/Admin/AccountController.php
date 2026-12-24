<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\EventLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Lets any signed-in admin change their own email and password.
 */
class AccountController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $admin = $request->user('admin');
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $data = $request->validateWithBag('account', [
            'email' => ['required', 'email', 'max:255', Rule::unique('admins', 'email')->ignore($admin->id)],
            'current_password' => ['required', 'current_password:admin'],
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Email tidak valid.',
            'email.unique' => 'Email ini sudah dipakai admin lain.',
            'current_password.required' => 'Isi kata sandi saat ini untuk menyimpan perubahan.',
            'current_password.current_password' => 'Kata sandi saat ini salah.',
            'password.confirmed' => 'Ulangi kata sandi baru dengan sama persis.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
        ]);

        $admin->email = $data['email'];
        if (! empty($data['password'])) {
            $admin->password = $data['password'];
            $admin->setRememberToken(Str::random(60));
        }
        $admin->save();
        $request->session()->regenerate();

        EventLogger::success('admin.account_updated', ['password_changed' => ! empty($data['password'])]);

        return back()->with('success', empty($data['password']) ? 'Akun tersimpan.' : 'Kata sandi sudah diganti.');
    }
}
