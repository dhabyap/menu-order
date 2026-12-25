<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <title>Atur Ulang Kata Sandi · {{ config('platform.name') }}</title>
    <link rel="stylesheet" href="/css/fonts.css">
    <link rel="stylesheet" href="/assets/admin/login.css?v={{ @filemtime(public_path('assets/admin/login.css')) }}">
</head>
<body>
    <header class="page-top">
        <a class="brand" href="{{ route('landing') }}"><span class="mark">{{ mb_substr(config('platform.name'), 0, 1) }}</span><span>{{ config('platform.name') }}</span></a>
        <a class="back-link" href="{{ route('admin.login') }}"><span>←</span> Kembali masuk</a>
    </header>

    <main class="login-area">
        <div class="login-layout">
            <section class="welcome-panel" aria-label="Buat kata sandi baru">
                <div class="welcome-copy">
                    <h1>Buat kata sandi baru.</h1>
                    <p>Gunakan minimal 8 karakter agar dashboard tokomu tetap aman.</p>
                </div>
                <div class="welcome-note"><span>✓</span> Sesi lama akan otomatis keluar</div>
            </section>

            <section class="form-panel" aria-labelledby="reset-title">
                <h2 id="reset-title">Atur Ulang Kata Sandi</h2>
                <p class="form-intro">Isi kata sandi baru untuk akun pengelolamu.</p>
                @if($errors->any())
                    <div class="error-message" role="alert"><span>!</span><div>{{ $errors->first() }}</div></div>
                @endif
                <form method="post" action="{{ route('admin.password.update') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <div class="field">
                        <label for="email">Email pengelola</label>
                        <div class="input-wrap"><input id="email" type="email" name="email" required autocomplete="email" value="{{ old('email', $email) }}" placeholder="nama@toko.com"></div>
                    </div>
                    <div class="field">
                        <label for="password">Kata sandi baru</label>
                        <div class="input-wrap"><input id="password" type="password" name="password" required minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter"></div>
                    </div>
                    <div class="field">
                        <label for="password_confirmation">Ulangi kata sandi baru</label>
                        <div class="input-wrap"><input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" placeholder="Ketik ulang kata sandi"></div>
                    </div>
                    <button class="submit-button" type="submit">Simpan Kata Sandi Baru <span aria-hidden="true">→</span></button>
                </form>
            </section>
        </div>
    </main>
    <footer class="page-bottom">{{ config('platform.name') }}</footer>
</body>
</html>
