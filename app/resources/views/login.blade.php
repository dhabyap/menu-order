<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <title>Masuk Pengelola</title>
    <link rel="stylesheet" href="/css/fonts.css">
    <link rel="stylesheet" href="/assets/admin/login.css?v={{ @filemtime(public_path('assets/admin/login.css')) }}">
</head>
<body>
    <header class="page-top">
        <a class="brand" href="{{ route('landing') }}"><span class="mark">{{ mb_substr(config('platform.name'), 0, 1) }}</span><span>{{ config('platform.name') }}</span></a>
    </header>

    <main class="login-area">
        <div class="login-layout">
            <section class="welcome-panel" aria-label="Selamat datang">
                <div class="welcome-kicker"><span>✿</span> Ruang pengelola</div>
                <div class="welcome-copy">
                    <h1>Kelola tokomu dari sini.</h1>
                    <p>Masuk untuk mengelola menu, meninjau pesanan, dan memperbarui informasi tokomu.</p>
                </div>
                <div class="welcome-note"><span>✓</span> Dashboard khusus pengelola toko</div>
            </section>

            <section class="form-panel" aria-labelledby="login-title">
                <div class="eyebrow">Selamat datang kembali</div>
                <h2 id="login-title">Masuk Pengelola</h2>
                <p class="form-intro">Gunakan akun pengelola untuk melanjutkan.</p>
                @if($errors->any())
                    <div class="error-message" role="alert"><span>!</span><div>{{ $errors->first('email') }}</div></div>
                @endif
                @if(session('success'))
                    <div class="success-message" role="status"><span>✓</span><div>{{ session('success') }}</div></div>
                @endif
                <form method="post" action="{{ route('admin.login.post', [], false) }}">
                    @csrf
                    <div class="field">
                        <label for="email">Email</label>
                        <div class="input-wrap"><span class="input-icon" aria-hidden="true">✉</span><input id="email" type="email" name="email" required autofocus autocomplete="username" value="{{ old('email') }}" placeholder="nama@toko.com"></div>
                    </div>
                    <div class="field">
                        <label for="password">Kata sandi</label>
                        <div class="input-wrap"><span class="input-icon" aria-hidden="true">⌑</span><input id="password" type="password" name="password" required autocomplete="current-password" placeholder="Masukkan kata sandi"></div>
                    </div>
                    <div class="remember-row">
                        <label class="remember"><input type="checkbox" name="remember" value="1"> Ingat saya di perangkat ini</label>
                        <a class="forgot-link" href="{{ route('admin.password.request') }}">Lupa kata sandi?</a>
                    </div>
                    <button class="submit-button" type="submit">Masuk ke Dashboard <span aria-hidden="true">→</span></button>
                </form>
                <p class="secure-note"><span aria-hidden="true">◈</span> Halaman ini hanya dapat diakses oleh pengelola.</p>
                <p class="secure-note">Belum punya toko? <a class="forgot-link" href="{{ route('register') }}">Daftar gratis sekarang</a></p>
            </section>
        </div>
    </main>
    <footer class="page-bottom">{{ config('platform.name') }}</footer>
</body>
</html>
