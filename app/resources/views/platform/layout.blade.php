<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <title>@yield('title') · {{ config('platform.name') }}</title>
    <link rel="stylesheet" href="/css/fonts.css">
    <link rel="stylesheet" href="/assets/admin/admin.css?v={{ @filemtime(public_path('assets/admin/admin.css')) }}">
</head>
<body>
<div class="shell">
    <header class="top">
        <a class="brand" href="{{ route('platform.index') }}"><span class="mark">{{ mb_substr(config('platform.name'), 0, 1) }}</span><span class="brand-text">{{ config('platform.name') }}<small>Panel platform</small></span></a>
        <div class="top-actions">
            <a class="top-link" href="{{ route('landing') }}">Halaman depan</a>
            <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="logout-button" type="submit">Keluar</button></form>
        </div>
    </header>
    <nav class="tabs" aria-label="Menu panel">
        <a class="tab-link @if(request()->routeIs('platform.index', 'platform.stores.*')) active @endif" href="{{ route('platform.index') }}">Toko</a>
        <a class="tab-link @if(request()->routeIs('platform.system')) active @endif" href="{{ route('platform.system') }}">Sistem &amp; akun</a>
    </nav>
    <main class="admin-shell">
        @if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
        @if($credentials = session('credentials'))
            <section class="credentials" aria-labelledby="credentials-title">
                <h2 id="credentials-title">Simpan data masuk ini sekarang</h2>
                <span>Kata sandi hanya ditampilkan sekali.</span>
                <dl><dt>Email</dt><dd>{{ $credentials['email'] }}</dd><dt>Kata sandi</dt><dd><code>{{ $credentials['password'] }}</code></dd></dl>
                <textarea id="credentials-text" hidden>{{ $credentials['text'] }}</textarea>
                <button class="button button-primary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('credentials-text').value).then(()=>this.textContent='Tersalin',()=>this.textContent='Gagal menyalin, salin manual')">Salin pesan untuk pemilik</button>
                @if($credentials['whatsapp_url'])<a class="button button-soft" href="{{ $credentials['whatsapp_url'] }}" target="_blank" rel="noopener noreferrer">Kirim lewat WhatsApp</a>@endif
            </section>
        @endif
        @yield('content')
    </main>
</div>
</body>
</html>
