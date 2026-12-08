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
    <link rel="stylesheet" href="{{ asset('assets/admin/admin.css') }}?v=2">
</head>
<body>
<div class="shell">
    @include('admin.partials.header')

    <nav class="tabs" aria-label="Tabs dashboard">
        <button class="tab-link" data-tab="ringkasan">Ringkasan</button>
        <button class="tab-link" data-tab="menu">Menu</button>
        <button class="tab-link" data-tab="kategori">Kategori</button>
        <button class="tab-link" data-tab="pesanan">Pesanan</button>
        <button class="tab-link" data-tab="pengaturan">Pengaturan</button>
        <button class="tab-link" data-tab="toko">Toko</button>
    </nav>

    <main class="admin-shell">
        @include('admin.partials.intro')
        @include('admin.partials.stats')

        <section class="panel tab-panel active" data-tab="ringkasan" aria-labelledby="tab-summary-title">
            <div class="panel-heading" id="tab-summary-head">
                <div>
                    <h2 id="tab-summary-title">Ringkasan</h2>
                    <p>Stat cepat, pesanan terbaru, dan riwayat aktivitas.</p>
                </div>
                <div class="tab-actions">
                    <button class="button button-soft button-small" type="button" id="quick-add-menu">Tambah Menu</button>
                    <button class="button button-soft button-small" type="button" id="quick-export" data-export-url="{{ route('admin.orders.export') }}">Export CSV</button>
                    <span class="orders-live" id="quick-orders-live" aria-live="polite"></span>
                </div>
            </div>

            <div class="table-scroll">
                <table class="orders-table" id="recent-orders-table">
                    <thead><tr><th>Kode</th><th>Pemesan</th><th>Total</th><th>Status</th></tr></thead>
                    <tbody id="recent-orders-body"></tbody>
                </table>
            </div>
            <p class="footer-note">Klik kode pada kolom untuk lihat detail pesanan.</p>

            <div class="table-scroll">
                <table class="orders-table" id="activity-log-table">
                    <thead><tr><th>Waktu</th><th>Aksi</th><th>Deskripsi</th></tr></thead>
                    <tbody id="recent-activity-body"></tbody>
                </table>
            </div>

            <div class="panel-heading" style="margin-top: 24px;">
                <div>
                    <h2>Log Sistem</h2>
                    <p>Peristiwa terstruktur dari seluruh aplikasi — checkout, login, backup, error browser.</p>
                </div>
                <div class="tab-actions" id="system-log-filters">
                    <button class="button button-soft button-small" data-level="all" type="button">Semua</button>
                    <button class="button button-soft button-small" data-level="critical" type="button">Critical</button>
                    <button class="button button-soft button-small" data-level="error" type="button">Error</button>
                    <button class="button button-soft button-small" data-level="warning" type="button">Warning</button>
                </div>
            </div>
            <div class="table-scroll">
                <table class="orders-table" id="system-log-table">
                    <thead><tr><th>Waktu</th><th>Level</th><th>Peristiwa</th><th>Deskripsi</th><th>Request ID</th></tr></thead>
                    <tbody id="system-log-body">
                        <tr><td colspan="5" style="text-align:center; color: var(--muted);">Memuat…</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel tab-panel menu-workspace" data-tab="menu" aria-labelledby="tab-menu-title">
            <div class="menu-heading">
                <div>
                    <p class="menu-kicker">Katalog kedai</p>
                    <h2 id="tab-menu-title">Menu kedai</h2>
                    <p>Kelola harga, ketersediaan, dan pilihan pelanggan.</p>
                </div>
                <button class="button button-primary" type="button" id="open-add-menu"><span aria-hidden="true">＋</span> Tambah menu</button>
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

        <section class="panel tab-panel" data-tab="pesanan" aria-labelledby="tab-orders-title">
            <div class="panel-heading" id="tab-orders-head">
                <div>
                    <h2 id="tab-orders-title">Riwayat Pesanan</h2>
                    <p>Pesanan yang masuk tersimpan di database toko. Ubah status untuk memproses pesanan.</p>
                </div>
            </div>
            <div class="menu-workspace">
                <div class="menu-toolbar orders-toolbar">
                    <label class="menu-search orders-search" for="orders-search">
                        <span aria-hidden="true">⌕</span>
                        <input id="orders-search" type="search" placeholder="Cari kode, nama, telepon" autocomplete="off" aria-label="Cari pesanan">
                        <kbd>Ctrl K</kbd>
                    </label>
                    <div class="menu-filters orders-filters">
                        <select id="orders-status-filter" class="menu-filter" aria-label="Filter status pesanan">
                            <option value="">Semua status</option>
                            <option value="pending">Menunggu</option>
                            <option value="processing">Sedang Diproses</option>
                            <option value="completed">Selesai</option>
                            <option value="cancelled">Dibatalkan</option>
                        </select>
                        <label class="menu-filter order-date-filter">
                            <input type="date" id="orders-from" aria-label="Tanggal mulai" />
                            <span>Dari</span>
                        </label>
                        <label class="menu-filter order-date-filter">
                            <input type="date" id="orders-to" aria-label="Tanggal akhir" />
                            <span>Sampai</span>
                        </label>
                        <a class="menu-filter button button-soft button-small" href="{{ route('admin.orders.export') }}" download aria-label="Export CSV">Export CSV</a>
                    </div>
                </div>
                <div class="menu-table-wrap orders-table-wrap">
                    <table class="menu-table orders-table" id="orders-table">
                        <thead>
                            <tr>
                                <th>Kode</th>
                                <th>Pemesan</th>
                                <th>Layanan</th>
                                <th>Rincian Menu</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Aksi</th>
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
                    <h2 id="tab-settings-title">Pengaturan Toko</h2>
                    <p>Informasi ini digunakan pada halaman katalog dan saat pelanggan membuat pesanan.</p>
                </div>
                <div class="orders-heading-actions">
                    <button class="button button-soft button-small" type="button" id="backup-now">Backup Sekarang</button>
                    <button class="button button-soft button-small" type="button" id="backup-refresh">⟳ Muat ulang</button>
                </div>
            </div>
            <div class="settings-panel">
                @include('admin.partials.settings', ['hideOwnHeading' => true])
            </div>
        </section>

        <section class="panel tab-panel" data-tab="toko" aria-labelledby="tab-stores-title">
            <div class="panel-heading" id="tab-stores-head">
                <div>
                    <h2 id="tab-stores-title">Kelola Toko</h2>
                    <p>Buat toko baru, pindah toko aktif, dan undang pengelola lain.</p>
                </div>
            </div>
            @include('admin.partials.stores')
        </section>
    </main>
</div>
@include('admin.partials.order-detail-dialog')
@include('admin.partials.add-menu-dialog')
<script src="{{ asset('assets/admin/admin.js') }}?v=2"></script>
</body>
</html>
