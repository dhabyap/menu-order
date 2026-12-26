<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Dashboard Pengelola · {{ $storeName }}</title>
    <link rel="preload" href="/css/fonts.css" as="style" />
    <link rel="stylesheet" href="/css/fonts.css" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="/css/fonts.css"></noscript>
    <link rel="stylesheet" href="{{ asset('assets/admin/admin.css') }}?v={{ @filemtime(public_path('assets/admin/admin.css')) }}">
    <style>:root{!! '{'.\App\Support\StoreTheme::cssVariables().'}' !!}</style>
</head>
<body data-store-base="/{{ \App\Support\CurrentStore::get()->slug }}">
@if(auth('admin')->user()->isPlatformAdmin())
<div class="platform-bar"><span>Kamu sedang di dashboard <strong>{{ $storeName }}</strong> sebagai admin platform.</span><a href="{{ route('platform.index') }}">Kembali ke semua toko</a></div>
@endif
@php($isCashier = auth('admin')->user()->isCashier())
<div class="shell">
    @include('admin.partials.header')

    <nav class="tabs store-tabs" aria-label="Bagian dashboard">
        <button class="tab-link active" type="button" data-tab="ringkasan"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 13h6V4H4zM14 20h6V4h-6zM4 20h6v-3H4z"/></svg><span>Ringkasan</span></button>
        <button class="tab-link" type="button" data-tab="pesanan"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6"/></svg><span>Pesanan</span><span class="tab-count" data-pending-count title="Pesanan menunggu" @if(! $overview['counts']['pending']) hidden @endif>{{ $overview['counts']['pending'] }}</span></button>
        <button class="tab-link" type="button" data-tab="menu"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3v18M4 3v5a3 3 0 0 0 6 0V3M17 21v-7M17 14c-2 0-3-2-3-5s1-6 3-6z"/></svg><span>Menu</span></button>
        @unless($isCashier)
            <button class="tab-link" type="button" data-tab="kategori"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10"/></svg><span>Kategori</span></button>
        @endunless
        <button class="tab-link" type="button" data-tab="pengaturan"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/></svg><span class="label-wide">{{ $isCashier ? 'Akun' : 'Pengaturan' }}</span><span class="label-narrow">{{ $isCashier ? 'Akun' : 'Atur' }}</span></button>
        @unless($isCashier)
            <button class="tab-link" type="button" data-tab="langganan"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18"/></svg><span>Paket</span></button>
        @endunless
    </nav>

    <main class="admin-shell">
        <p class="notice error" id="monitor-warning" role="alert" hidden></p>
        @include('admin.partials.intro')

        <section class="tab-panel active" data-tab="ringkasan" id="overview" aria-label="Ringkasan">
            @include('admin.partials.overview')
        </section>

        <section class="panel tab-panel menu-workspace" data-tab="menu" aria-labelledby="tab-menu-title">
            <div class="menu-heading">
                <div>
                    <p class="menu-kicker">Katalog toko</p>
                    <h2 id="tab-menu-title">Menu toko</h2>
                    <p>Kelola harga, ketersediaan, dan pilihan pelanggan.</p>
                </div>
                @unless($isCashier)
                    <button class="button button-primary" type="button" id="open-add-menu"><span aria-hidden="true">＋</span> Tambah menu</button>
                @endunless
            </div>
            <div class="menu-toolbar">
                <label class="menu-search" for="products-search"><span aria-hidden="true">⌕</span><input id="products-search" type="search" placeholder="Cari nama atau kategori menu" autocomplete="off"><kbd>Ctrl K</kbd></label>
                <div class="menu-filters" role="group" aria-label="Filter status menu">
                    <button class="menu-filter active" type="button" data-menu-filter="all" aria-pressed="true">Semua <span>{{ $products->count() }}</span></button>
                    <button class="menu-filter" type="button" data-menu-filter="available" aria-pressed="false">Tersedia</button>
                    <button class="menu-filter" type="button" data-menu-filter="recommended" aria-pressed="false">Rekomendasi</button>
                </div>
            </div>
            <div class="menu-table-wrap">
                @include('admin.partials.menu-table', ['products' => $products])
            </div>
            <p class="menu-result-count" id="menu-result-count" aria-live="polite">{{ $products->count() }} menu</p>
        </section>

        @unless($isCashier)
        <section class="panel tab-panel" data-tab="kategori" aria-labelledby="tab-categories-title">
            <div class="panel-heading" id="tab-categories-head">
                <div>
                    <h2 id="tab-categories-title">Kategori Menu</h2>
                    <p>Kelola kategori produk, urutan tampil, dan status aktif.</p>
                </div>
                <button class="button button-primary" type="button" id="open-add-category">
                    <span aria-hidden="true">＋</span> Tambah Kategori
                </button>
            </div>
            <div class="categories-table-wrap">
                @include('admin.partials.categories', ['categories' => $categories ?? []])
            </div>
        </section>
        @endunless

        <section class="panel tab-panel" data-tab="pesanan" aria-labelledby="tab-orders-title">
            <div class="panel-heading" id="tab-orders-head">
                <div>
                    <h2 id="tab-orders-title">Riwayat Pesanan</h2>
                    <p>Tekan Proses saat mulai dibuat, lalu Selesaikan setelah diterima pelanggan.</p>
                </div>
                @unless($isCashier)
                    <a class="button button-soft" href="{{ route('admin.orders.export') }}" download>Unduh CSV</a>
                @endunless
            </div>
            <div class="menu-workspace">
                <div class="status-tabs" role="group" aria-label="Filter status pesanan">
                    <button type="button" class="active" data-orders-status="" aria-pressed="true">Semua</button>
                    @foreach(\App\Support\OrderStatus::labels() as $value => $label)<button type="button" data-orders-status="{{ $value }}" aria-pressed="false">{{ $label }} <span data-count="{{ $value }}">{{ $overview['counts'][$value] }}</span></button>@endforeach
                </div>
                <div class="menu-toolbar orders-toolbar">
                    <label class="menu-search orders-search" for="orders-search">
                        <span aria-hidden="true">⌕</span>
                        <input id="orders-search" type="search" placeholder="Cari kode, nama, telepon" autocomplete="off" aria-label="Cari pesanan">
                    </label>
                    <div class="order-dates">
                        <label>Dari <input type="date" id="orders-from"></label>
                        <label>Sampai <input type="date" id="orders-to"></label>
                    </div>
                </div>
                <div class="menu-table-wrap orders-table-wrap">
                    <table class="menu-table orders-table" id="orders-table">
                        <thead>
                            <tr>
                                <th>Pemesan</th><th>Pesanan</th><th>Layanan</th><th>Total</th><th>Status</th><th><span class="sr-only">Tindakan</span></th>
                            </tr>
                        </thead>
                        <tbody id="orders-body">
                            @include('admin.partials.orders-rows', ['orders' => $orders])
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section class="panel tab-panel" data-tab="pengaturan" aria-labelledby="tab-settings-title">
            <div class="panel-heading" id="tab-settings-head">
                <div>
                    <h2 id="tab-settings-title">{{ $isCashier ? 'Akun Saya' : 'Pengaturan Toko' }}</h2>
                    <p>{{ $isCashier ? 'Perbarui email dan kata sandi akun kasir Anda.' : 'Informasi ini digunakan pada halaman katalog dan saat pelanggan membuat pesanan.' }}</p>
                </div>
                @unless($isCashier)
                    <button class="button button-soft" type="button" data-go-account>Ganti kata sandi</button>
                @endunless
            </div>
            <div class="settings-panel">
                @if($isCashier)
                    <div class="settings-content">
                        @include('admin.partials.account')
                    </div>
                @else
                    @include('admin.partials.settings', ['hideOwnHeading' => true])
                @endif
            </div>
        </section>

        @unless($isCashier)
        <section class="panel tab-panel" data-tab="langganan" id="langganan" aria-labelledby="tab-billing-title">
            <div class="panel-heading">
                <div>
                    <h2 id="tab-billing-title">Paket &amp; Tagihan</h2>
                    <p>Kelola paket aktif tokomu, kuota menu, dan riwayat tagihan langganan.</p>
                </div>
                <span class="flag">{{ $planSummary['label'] }}</span>
            </div>
            <div class="settings-panel">
                <div class="settings-content">
                    @include('admin.partials.billing')
                </div>
            </div>
        </section>
        @endunless
    </main>
</div>
@include('admin.partials.order-detail-dialog')
@include('admin.partials.qr-dialog')
@include('admin.partials.add-menu-dialog')
<script src="{{ asset('assets/admin/admin.js') }}?v={{ @filemtime(public_path('assets/admin/admin.js')) }}"></script>
</body>
</html>
