<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <title>@yield('title') · {{ config('platform.name') }}</title>
    <meta name="description" content="@yield('description', config('platform.name'))">
    <link rel="stylesheet" href="/css/fonts.css">
    <link rel="stylesheet" href="/assets/landing/landing.css?v={{ @filemtime(public_path('assets/landing/landing.css')) }}">
</head>
<body>
    <header class="nav wrap">
        <a class="logo" href="{{ route('landing') }}">{{ config('platform.name') }}</a>
        <nav aria-label="Navigasi utama">
            <a href="{{ route('landing') }}#gaya">Gaya</a>
            <a href="{{ route('landing') }}#cara">Cara kerja</a>
            <a href="{{ route('pages.pricing') }}">Harga</a>
            <a href="{{ route('pages.faq') }}">Bantuan</a>
            <a class="login" href="{{ route('admin.login') }}">Masuk</a>
        </nav>
    </header>

    <main>
        <section class="doc-hero">
            <div class="wrap">
                <h1>@yield('heading')</h1>
                <p>@yield('subheading')</p>
            </div>
        </section>
        <section class="doc-body wrap">
            @yield('content')
        </section>
    </main>

    <footer class="wrap">
        <span>{{ config('platform.name') }}, {{ now()->year }}</span>
        <nav class="footer-links" aria-label="Tautan informasi">
            <a href="{{ route('landing') }}">Halaman depan</a>
            <a href="{{ route('pages.pricing') }}">Harga</a>
            <a href="{{ route('pages.faq') }}">Bantuan &amp; FAQ</a>
            <a href="{{ route('pages.terms') }}">Syarat &amp; Ketentuan</a>
            <a href="{{ route('pages.privacy') }}">Kebijakan Privasi</a>
            <a href="{{ route('admin.login') }}">Masuk pengelola toko</a>
        </nav>
    </footer>
</body>
</html>
