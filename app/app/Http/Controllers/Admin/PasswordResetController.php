<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\EventLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * Self-service forgot and reset password flow for store and platform admins.
 */
class PasswordResetController extends Controller
{
    public function showForgotForm()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'email' => ['required', 'email'],
        ], [
            'email.required' => 'Masukkan alamat email pengelola.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $status = Password::broker('admins')->sendResetLink(['email' => $data['email']]);

        if ($status === Password::RESET_LINK_SENT) {
            EventLogger::success('admin.password_reset_requested', [
                'email' => $data['email'],
            ]);
        }

        // Always return a neutral message so callers cannot probe registered emails.
        return back()->with('success', 'Jika email tersebut terdaftar, tautan untuk mengatur ulang kata sandi telah dikirim.');
    }

    public function showResetForm(Request $request, string $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.confirmed' => 'Ulangi kata sandi baru dengan sama persis.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
        ]);

        $status = Password::broker('admins')->reset(
            $data,
            function (Admin $admin, string $password): void {
                $admin->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();
            },
        );

        if ($status === Password::PASSWORD_RESET) {
            EventLogger::success('admin.password_reset_completed', [
                'email' => $data['email'],
            ]);

            return redirect()->route('admin.login')
                ->with('success', 'Kata sandi berhasil diatur ulang. Silakan masuk dengan kata sandi baru.');
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => 'Tautan atur ulang kata sandi tidak valid atau sudah kedaluwarsa.']);
    }
}
