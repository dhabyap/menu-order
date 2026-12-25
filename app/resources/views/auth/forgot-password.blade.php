<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <title>Lupa Kata Sandi · {{ config('platform.name') }}</title>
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
            <section class="welcome-panel" aria-label="Bantuan kata sandi">
                <div class="welcome-copy">
                    <h1>Pulihkan akses tokomu.</h1>
                    <p>Masukkan email pengelola yang terdaftar. Kami akan mengirim tautan untuk membuat kata sandi baru.</p>
                </div>
                <div class="welcome-note"><span>✓</span> Tautan berlaku selama 60 menit</div>
            </section>

            <section class="form-panel" aria-labelledby="forgot-title">
                <h2 id="forgot-title">Lupa Kata Sandi</h2>
                <p class="form-intro">Kami kirim tautan atur ulang ke email pengelolamu.</p>
                @if($errors->any())
                    <div class="error-message" role="alert"><span>!</span><div>{{ $errors->first() }}</div></div>
                @endif
                @if(session('success'))
                    <div class="success-message" role="status"><span>✓</span><div>{{ session('success') }}</div></div>
                @endif
                <form method="post" action="{{ route('admin.password.email') }}">
                    @csrf
                    <div class="field">
                        <label for="email">Email pengelola</label>
                        <div class="input-wrap"><input id="email" type="email" name="email" required autofocus autocomplete="email" value="{{ old('email') }}" placeholder="nama@toko.com"></div>
                    </div>
                    <button class="submit-button" type="submit">Kirim Tautan Atur Ulang <span aria-hidden="true">→</span></button>
                </form>
                <p class="secure-note"><a class="forgot-link" href="{{ route('admin.login') }}">Kembali ke halaman masuk</a></p>
            </section>
        </div>
    </main>
    <footer class="page-bottom">{{ config('platform.name') }}</footer>
</body>
</html>
