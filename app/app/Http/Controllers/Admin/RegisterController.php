<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Notifications\StoreWelcomeNotification;
use App\Services\EventLogger;
use App\Services\StoreProvisioner;
use App\Support\StoreTheme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Throwable;

/**
 * Self-service store registration and email verification for new store owners.
 */
class RegisterController extends Controller
{
    public function __construct(private readonly StoreProvisioner $provisioner) {}

    public function showForm(Request $request)
    {
        if (Auth::guard('admin')->check()) {
            return redirect('/admin');
        }

        return view('auth.register', [
            'selectedPlan' => $request->query('plan', 'starter'),
            'presets' => StoreTheme::PRESETS,
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        // Bots fill hidden honeypot field; ignore silently.
        if ($request->filled('website')) {
            return redirect()->route('landing');
        }

        $digits = preg_replace('/\D/', '', (string) $request->input('whatsapp')) ?? '';
        $normalizedWa = match (true) {
            $digits === '' => null,
            str_starts_with($digits, '0') => '62'.substr($digits, 1),
            str_starts_with($digits, '8') => '62'.$digits,
            default => $digits,
        };

        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
            'slug' => Str::lower(trim((string) $request->input('slug'))),
            'whatsapp' => $normalizedWa,
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => StoreProvisioner::slugRules(),
            'email' => StoreProvisioner::emailRules(),
            'whatsapp' => ['nullable', 'regex:/^62[1-9][0-9]{7,12}$/D'],
            'preset' => ['nullable', Rule::in(array_keys(StoreTheme::PRESETS))],
            'password' => ['required', 'confirmed', Password::min(8)],
            'terms' => ['accepted'],
        ], array_merge(StoreProvisioner::messages(), [
            'password.required' => 'Kata sandi wajib diisi.',
            'password.confirmed' => 'Ulangi kata sandi dengan sama persis.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'terms.accepted' => 'Setujui Syarat & Ketentuan dan Kebijakan Privasi untuk melanjutkan.',
        ]));

        [$store, $admin] = $this->provisioner->register($data);

        try {
            $admin->notify(new StoreWelcomeNotification($store));
        } catch (Throwable) {
            // Mail transport failure must never block onboarding.
        }

        Auth::guard('admin')->login($admin);
        $request->session()->regenerate();

        EventLogger::success('store.self_registered', [
            'subject_type' => 'store',
            'subject_id' => $store->id,
            'slug' => $store->slug,
            'email' => $admin->email,
        ]);

        return redirect('/admin')->with('success', "Selamat datang! Toko {$store->name} sudah aktif di {$store->url()}.");
    }

    public function verifyEmail(Request $request, int $id, string $hash): RedirectResponse
    {
        $admin = Admin::findOrFail($id);

        if (! hash_equals(sha1($admin->email), $hash)) {
            abort(403, 'Tautan verifikasi tidak valid.');
        }

        if (! $admin->hasVerifiedEmail()) {
            $admin->markEmailAsVerified();
            EventLogger::success('admin.email_verified', ['admin_id' => $admin->id]);
        }

        return redirect('/admin')->with('success', 'Email pengelola berhasil diverifikasi.');
    }

    public function resendVerification(Request $request): RedirectResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');

        if ($admin->hasVerifiedEmail() || $admin->isPlatformAdmin() || ! $admin->store) {
            return back();
        }

        try {
            $admin->notify(new StoreWelcomeNotification($admin->store));
        } catch (Throwable) {
            return back()->withErrors(['email' => 'Gagal mengirim ulang email verifikasi. Coba lagi nanti.']);
        }

        return back()->with('success', 'Email verifikasi telah dikirim ulang ke '.$admin->email.'.');
    }
}
