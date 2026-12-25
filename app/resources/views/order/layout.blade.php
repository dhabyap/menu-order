{{-- Shared frame of the pages a customer sees after ordering. --}}
@php
    use App\Support\CurrentStore;
    use App\Support\StoreTheme;

    $brandSettings = CurrentStore::settings();
    $brandName = trim((string) ($brandSettings['store_name'] ?? '')) ?: 'Toko';
    $brandTagline = trim((string) ($brandSettings['store_tagline'] ?? ''));
    $brandLogo = app(\App\Support\StoreBrand::class)->current()['logoUrl'];
    $version = fn (string $file) => $file.'?v='.@filemtime(public_path($file));
@endphp
<!DOCTYPE html>
<html lang="id" data-theme="{{ StoreTheme::name($brandSettings['theme'] ?? null) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    {{-- The address holds the private order token; do not pass it to other sites. --}}
    <meta name="referrer" content="same-origin">
    <title>@yield('title') — {{ $brandName }}</title>
    <link rel="stylesheet" href="/css/fonts.css">
    @foreach (['/assets/catalog/catalog.css', '/assets/catalog/themes.css', '/assets/catalog/order.css'] as $sheet)
    <link rel="stylesheet" href="{{ $version($sheet) }}">
    @endforeach
    <style>:root{!! '{'.StoreTheme::cssVariables().'}' !!}</style>
</head>
<body>
<div class="shell">
    @include('partials.admin-bar')
    <header class="top" id="top">
        <a class="brand" href="{{ CurrentStore::url() }}">
            @if ($brandLogo)
                <img class="brand-logo" src="{{ $brandLogo }}" alt="">
            @else
                <span class="mark" aria-hidden="true">{{ mb_substr($brandName, 0, 1) }}</span>
            @endif
            <span class="brand-text">{{ $brandName }}</span>
        </a>
        <a class="btn-cart-top" href="{{ CurrentStore::url() }}">Lihat menu</a>
    </header>

    <main class="order-page">
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="footer-brand">
            <span>
                <strong>{{ $brandName }}</strong>
                @if ($brandTagline !== '')<small>{{ $brandTagline }}</small>@endif
            </span>
        </div>
        <div class="footer-links">
            <a href="{{ CurrentStore::url() }}">Menu</a>
            <a href="{{ CurrentStore::url('/track') }}">Cek pesanan</a>
        </div>
    </footer>
</div>
@yield('scripts')
</body>
</html>
