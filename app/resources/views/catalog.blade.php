<!DOCTYPE html>
@php
  $heading = $settings['hero_heading'] ?? 'Pilih favoritmu.';
  $longestWord = max(array_map('mb_strlen', preg_split('/\s+/u', trim($heading)) ?: [$heading]));
@endphp
<html lang="id" data-store-base="/{{ \App\Support\CurrentStore::get()->slug }}" @if(\App\Models\Store::default()?->is(\App\Support\CurrentStore::get())) data-default-store @endif data-theme="{{ \App\Support\StoreTheme::name($settings['theme'] ?? null, request()->query('tema')) }}">

<head>
  <meta charset="utf-8" />
  <meta name="viewport"
    content="width=device-width,initial-scale=1,viewport-fit=cover" />
  <title>{{ $settings['store_name'] ?? 'Toko' }} — Katalog &amp; Pesanan Cepat</title>
  <meta property="og:title" content="{{ $settings['store_name'] ?? 'Toko' }} — Katalog &amp; Pesanan Cepat" />
  <meta property="og:description" content="{{ $settings['store_tagline'] ?? 'Telusuri katalog yang tersedia dan sesuaikan pesanan sebelum dikirim via WhatsApp.' }}" />
  <meta property="og:url" content="{{ url()->current() }}" />
  <meta property="og:type" content="website" />
  <meta name="twitter:card" content="summary" />
  <meta name="twitter:title" content="{{ $settings['store_name'] ?? 'Toko' }} — Katalog &amp; Pesanan Cepat" />
  <meta name="twitter:description" content="{{ $settings['store_tagline'] ?? 'Telusuri katalog yang tersedia dan sesuaikan pesanan sebelum dikirim via WhatsApp.' }}" />
  <link rel="preload" href="/css/fonts.css" as="style" />
  <link rel="stylesheet" href="/css/fonts.css" media="print" onload="this.media='all'">
  <noscript><link rel="stylesheet" href="/css/fonts.css"></noscript>
    <link rel="stylesheet" href="/assets/catalog/catalog.css?v={{ @filemtime(public_path('assets/catalog/catalog.css')) }}" />
  <link rel="stylesheet" href="/assets/catalog/themes.css?v={{ @filemtime(public_path('assets/catalog/themes.css')) }}" />
  <style>:root{!! '{'.\App\Support\StoreTheme::cssVariables().'}' !!}</style>
</head>

<body>
  <div class="shell">
    @include('partials.admin-bar')
    <!-- Top Navigation Bar -->
    <header class="top" id="top">
      <div class="brand">
        <span class="mark" id="brandMark">{{ mb_substr($settings['store_name'] ?? 'Toko', 0, 1) }}</span>
        <div class="brand-text">
          <span id="brandTitle">{{ $settings['store_name'] ?? 'Toko' }}</span>
          <small id="brandTagline"></small>
        </div>
      </div>
      <nav class="site-nav" aria-label="Navigasi utama">
        <a href="#productGrid">Katalog</a>
        <a href="#orderGuide">Cara pesan</a>
        @if(config('store.order_lookup'))
        <a href="#" id="navOrderHistory">Cek Pesanan</a>
        @endif
        <a href="#storeFooter">Kontak</a>
      </nav>
      <div class="top-actions">
        <button class="btn-cart-top" id="topCartBtn">
          <span>Keranjang</span>
          <span id="topCartCount" class="cart-count-badge">0</span>
        </button>
      </div>
    </header>

    <!-- Public Customer View -->
    <main id="viewPublic">
      <!-- Hero Section -->
      <section class="hero no-photos">
        <div class="hero-copy">
          <span class="badge-open" id="statusBadge" aria-live="polite">Pesan online</span>
          <h1 id="heroHeading" style="--chars:{{ max(6, mb_strlen($heading)) }};--word:{{ max(5, $longestWord) }}">{{ $heading }}</h1>
          <p id="heroDescription">{{ preg_replace('/\s*\R\s*/', "\n", trim($settings['hero_description'] ?? 'Telusuri menu yang tersedia dan sesuaikan pilihan sebelum memesan.')) }}</p>
          <div class="hero-actions">
            <a class="hero-action-primary" href="#productGrid">Lihat katalog</a>
            <a class="hero-action-secondary" href="#orderGuide">Cara pesan</a>
          </div>
          <div class="hero-badges" id="heroBadges" hidden>
          </div>
        </div>
        <div class="hero-photos" id="heroPhotos" data-count="3" hidden>
          <div class="hero-photo"></div><div class="hero-photo"></div><div class="hero-photo"></div>
        </div>
      </section>


      <div class="ticker" id="ticker" aria-hidden="true" hidden></div>
      <section class="cat-tiles" id="categoryTiles" aria-label="Pilih kategori" hidden></section>

      <!-- Catalog Sticky Tools -->
      <section class="catalog-tools" id="catalogTools" aria-label="Pencarian dan pengurutan katalog">
        <div class="search-box">
          <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="8.5" cy="8.5" r="6" /><path d="M13 13l5 5" /></svg>
          <input type="text" id="searchInput" placeholder="Cari produk atau menu" aria-label="Cari produk atau menu" />
        </div>
        <label class="catalog-sort-label" for="productSort">Urutkan
          <select id="productSort" class="catalog-sort" aria-label="Urutkan katalog">
            <option value="featured">Unggulan</option>
            <option value="name_asc">Nama: A–Z</option>
            <option value="price_asc">Harga: Termurah</option>
            <option value="price_desc">Harga: Termahal</option>
            <option value="most_viewed">Paling banyak dilihat</option>
            <option value="best_seller">Terlaris</option>
          </select>
        </label>
        <div class="filter-row">
          <nav class="category-nav" id="categoryNav" aria-label="Kategori Produk"></nav>
          <nav class="special-filters" id="specialFilters" aria-label="Filter Khusus"></nav>
        </div>
      </section>

      <section class="featured-section" id="featuredSection" aria-labelledby="featuredTitle" hidden>
        <div class="featured-heading"><h2 id="featuredTitle">Paling disukai</h2></div>
        <div class="products featured-products" id="featuredGrid"></div>
      </section>

      <section class="catalog-section" aria-labelledby="catalogTitle">
        <div class="catalog-section-heading"><h2 id="catalogTitle">Semua produk</h2><span id="catalogCount" class="catalog-count" aria-live="polite"></span></div>
        <div class="products" id="productGrid"></div>
      </section>

      <section class="order-guide" id="orderGuide" aria-labelledby="orderGuideTitle">
        <div class="section-heading">
          <h2 id="orderGuideTitle">Cara pesan</h2>
        </div>
        <ol class="order-steps">
          <li><span class="step-number">1</span><div><strong>Pilih produk</strong><p>Jelajahi katalog dan pilih item yang kamu inginkan.</p></div></li>
          <li><span class="step-number">2</span><div><strong>Atur pilihan</strong><p>Pilih varian yang tersedia, jumlah, dan tambahkan catatan bila perlu.</p></div></li>
          <li><span class="step-number">3</span><div><strong>Tinjau pesanan</strong><p>Periksa keranjang, lalu teruskan pesanan melalui WhatsApp.</p></div></li>
        </ol>
      </section>

      <section class="store-origin" id="storeOriginCard" aria-labelledby="storeOriginTitle">
        <div>
          <h2 id="storeOriginTitle">Lokasi toko</h2>
          <p class="store-origin-name" id="storeOriginName">{{ $settings['store_name'] ?? 'Toko' }}</p>
          <p class="store-origin-address" id="storeOriginAddress">{{ $settings['store_address'] ?? 'Alamat toko belum tersedia.' }}</p>
          <a class="store-origin-map" id="storeOriginMap" href="#" target="_blank" rel="noopener noreferrer" hidden>Buka di peta</a>
          <p class="store-origin-note">Pesanan diambil dan diantar dari lokasi ini.</p>
        </div>
        <div class="store-origin-map-frame" id="storeOriginMapFrame" hidden>
          <iframe id="storeOriginMapEmbed" title="Peta lokasi toko" loading="lazy" referrerpolicy="no-referrer" allowfullscreen onerror="this.style.display='none';document.getElementById('mapFallback').style.display='block';"></iframe>
          <div class="map-fallback" id="mapFallback" style="display:none">
            <p>Peta tidak dapat dimuat.</p>
            <a id="mapFallbackLink" href="#" target="_blank" rel="noopener noreferrer" class="btn-sec-action">Buka di Google Maps</a>
          </div>
        </div>
      </section>

      <footer class="site-footer" id="storeFooter">
      <a class="footer-brand" href="#top" aria-label="Kembali ke atas">
        <span class="footer-mark" id="footerMark">{{ mb_substr($settings['store_name'] ?? 'Toko', 0, 1) }}</span>
        <span><strong id="footerStoreName">{{ $settings['store_name'] ?? 'Toko' }}</strong><small id="footerStoreTagline">{{ $settings['store_tagline'] ?? 'Katalog dan pemesanan' }}</small></span>
      </a>
      <div class="footer-links"><a href="#productGrid">Katalog</a><a href="#orderGuide">Cara pesan</a>@if(config('store.order_lookup'))<button type="button" id="footerOrderHistory">Cek pesanan</button>@endif</div>
      <p class="footer-copy">&copy; <span id="footerYear"></span> <span id="footerCopyrightName">{{ $settings['store_name'] ?? 'Toko' }}</span></p>
      <p class="footer-address" id="footerStoreAddress" style="display:none;"></p>
      </footer>
    </main>

  </div>

  <!-- Floating Bottom Cart Bar -->
  <button class="float-cart" id="floatingCart" type="button" aria-label="Buka keranjang pesanan" style="display: none">
    <div class="float-info">
      <div class="cart-badge" id="floatBadge">0</div>
      <div>
        <span class="float-title">Pesanan Kamu</span>
        <span class="float-sub" id="floatSub">0 menu</span>
      </div>
    </div>
    <div class="float-right">
      <span class="float-total" id="floatTotal">Rp0</span>
    </div>
  </button>

  <!-- Cart Drawer / Bottom Sheet -->
  <div class="drawer-backdrop" id="cartBackdrop"></div>
  <aside class="drawer" id="cartDrawer" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="cartDrawerTitle" inert>
    <div class="drawer-head">
      <div>
        <h2 id="cartDrawerTitle">Pesanan Anda</h2>
        <span style="font-size: 14px; color: var(--muted)" id="cartDrawerSubtitle">0 menu</span>
      </div>
      <button class="btn-close" id="btnCloseCart" aria-label="Tutup keranjang">×</button>
    </div>

    <div class="drawer-body">
      <div id="cartItemsList"></div>

      <div
        style="margin-top: 24px">
        <span style="font-size: 18px; font-weight: 800; display: block; margin-bottom: 4px">Data Pemesan</span>
        <span class="field-hint" style="margin-bottom: 10px">Data pemesan disimpan di perangkat ini untuk memudahkan pesanan berikutnya. Pesanan yang dikirim tetap tersimpan di toko.</span>

        <div class="field">
          <label>Metode Pengambilan</label>
          <div class="service-toggle">
            <button class="btn-srv active" type="button" data-srv="Ambil Sendiri" id="srvPickup" aria-pressed="true">Ambil di Toko</button>
            <button class="btn-srv" type="button" data-srv="Antar" id="srvDelivery" aria-pressed="false">Antar</button>
          </div>
        </div>

        <div class="field" id="fieldName">
          <label for="inputName">Nama Kamu *</label>
          <input type="text" id="inputName" autocomplete="name" maxlength="80" aria-describedby="nameError" placeholder="Contoh: Rian" />
          <span class="field-error" id="nameError" aria-live="polite"></span>
        </div>

        <div class="field" id="fieldPhone">
          <label for="inputPhone">Nomor WhatsApp *</label>
          <input type="tel" id="inputPhone" autocomplete="tel" inputmode="tel" aria-describedby="phoneError" placeholder="Contoh: 0812 3456 7890" />
          <span class="field-error" id="phoneError" aria-live="polite"></span>
        </div>

        <div class="field" id="fieldAddress" style="display: none">
          <label for="inputAddress">Alamat Pengantaran *</label>
          <textarea id="inputAddress" autocomplete="street-address" maxlength="1000" rows="2" aria-describedby="addressError" placeholder="Nama jalan, nomor rumah, patokan..."></textarea>
          <span class="field-error" id="addressError" aria-live="polite"></span>
          <p class="field-hint">Tulis alamat lengkap. Ongkir akan dikonfirmasi melalui WhatsApp setelah pesanan masuk.</p>
        </div>

        <div class="field">
          <label for="inputNote">Catatan Tambahan (Opsional)</label>
          <input type="text" id="inputNote" placeholder="Contoh: bungkus terpisah atau titip di pos" />
        </div>
      </div>
    </div>

    <div class="drawer-foot">
      <div
        style="display: flex; justify-content: space-between; font-size: 14px; color: var(--muted); margin-bottom: 6px">
        <span>Subtotal</span>
        <span id="cartSubtotal" style="font-weight: 600; font-variant-numeric: tabular-nums">Rp0</span>
      </div>
      <div id="deliveryRow"
        style="display: none; flex-direction: column; gap: 4px; font-size: 14px; color: var(--muted); margin-bottom: 6px">
        <div style="display: flex; justify-content: space-between;">
          <span>Ongkos Kirim <small id="deliveryDistanceLabel"></small></span>
          <span id="deliveryFeeTotal" style="font-weight: 600; font-variant-numeric: tabular-nums">Rp0</span>
        </div>
        <div id="deliveryBreakdown" style="display: none; font-size: 14px; color: var(--muted); padding-left: 8px;">
          <span id="deliveryBreakdownText"></span>
          <span id="deliveryEstimateNote" style="color: var(--amber); margin-left: 4px;"></span>
        </div>
      </div>
      <div
        style="display: flex; justify-content: space-between; font-size: 18px; font-weight: 800; color: var(--ink); margin-bottom: 14px">
        <span>Total Bayar</span>
        <span id="cartGrandTotal" style="color: var(--brand); font-variant-numeric: tabular-nums">Rp0</span>
      </div>

      <p id="checkoutFeedback" class="checkout-hint" role="status" aria-live="polite" style="margin: -6px 0 8px"></p>
      <button class="btn-primary-action" id="btnCheckoutWA">
        <span>Kirim Pesanan via WhatsApp</span>
        <span id="btnCheckoutTotal">Rp0</span>
      </button>
      <p class="checkout-hint" id="checkoutHint">Pesanan akan disimpan terlebih dahulu, lalu WhatsApp terbuka untuk mengirim rincian ke toko.</p>
      <div class="checkout-sub-actions">
        <button class="btn-sec-action" id="btnCopyOrder">Salin Format Teks</button>
        <button class="btn-sec-action" id="btnClearCart" style="color: var(--rose)">Kosongkan</button>
      </div>
    </div>
  </aside>

  @if(config('store.order_lookup'))
  <!-- Order History Drawer / Bottom Sheet -->
  <div class="drawer-backdrop" id="historyBackdrop"></div>
  <aside class="drawer" id="historyDrawer" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="historyDrawerTitle" inert>
    <div class="drawer-head">
      <div>
        <h2 id="historyDrawerTitle">Cek Pesanan</h2>
        <span style="font-size: 14px; color: var(--muted)" id="historyDrawerSubtitle">Riwayat pesanan kamu</span>
      </div>
      <button class="btn-close" id="btnCloseHistory" type="button" aria-label="Tutup cek pesanan">&times;</button>
    </div>

    <div class="drawer-body">
      <div class="history-search">
        <div class="field" style="margin-bottom: 10px">
          <label for="historyPhone">Nomor WhatsApp</label>
          <input type="tel" id="historyPhone" autocomplete="tel" inputmode="tel" placeholder="Contoh: 0812 3456 7890" />
        </div>
        <div class="field" style="margin-bottom: 10px; display: none;" id="otpField">
          <label for="historyOtp">Kode OTP (6 digit)</label>
          <input type="text" id="historyOtp" autocomplete="one-time-code" inputmode="numeric" maxlength="6" placeholder="Masukkan kode OTP" />
        </div>
        <div class="history-search-actions">
          <button class="btn-primary-action" id="btnFindHistory" type="button" style="display: none;">
            <span>Cari Pesanan</span>
          </button>
          <button class="btn-sec-action" id="btnRequestOtp" type="button" style="display: none;">
            <span>Kirim Kode OTP</span>
          </button>
          <button class="btn-sec-action" id="historyRefresh" type="button" style="display: none;">Muat Ulang</button>
        </div>
        <p class="field-hint" style="margin: 10px 0 0">Pesanan ditampilkan berdasarkan nomor WhatsApp yang dipakai saat memesan. Kode OTP akan dikirim ke WhatsApp Anda.</p>
      </div>

      <p class="history-hint" id="historyHint" role="status" aria-live="polite"></p>
      <div id="historyList"></div>
    </div>
  </aside>
  @endif

  <!-- Customize Product Modal -->
  <div class="modal-wrap" id="customModal" aria-hidden="true" inert>
    <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="modalDrinkTitle" aria-describedby="modalDrinkDesc">
      <div class="modal-drink-image" id="modalDrinkImage" hidden></div>
      <div class="modal-head">
        <div>
          <h3 id="modalDrinkTitle">Nama menu</h3>
          <p id="modalDrinkDesc">Deskripsi menu</p>
        </div>
        <button class="btn-close" id="btnCloseModal" type="button" aria-label="Tutup penyesuaian menu">×</button>
      </div>
      <div class="modal-scroll" id="modalOptionsBody"></div>
      <div class="modal-note">
        <div class="field" style="margin-bottom: 0">
          <label for="customItemNote">Catatan untuk item ini (opsional)</label>
          <textarea id="customItemNote" rows="2" maxlength="120" placeholder="Contoh: warna, ukuran, atau catatan khusus"></textarea>
        </div>
      </div>
      <div class="modal-foot">
        <div class="modal-stepper">
          <button type="button" id="modalQtyMinus" aria-label="Kurangi jumlah">−</button>
          <span id="modalQtyVal" aria-live="polite">1</span>
          <button type="button" id="modalQtyPlus" aria-label="Tambah jumlah">+</button>
        </div>
        <button class="btn-primary-action" id="btnConfirmCustom" style="flex: 1">
          <span>Tambah ke Pesanan</span>
          <span id="modalTotalPrice">Rp0</span>
        </button>
      </div>
    </div>
  </div>

  <div class="modal-wrap" id="clearCartModal" aria-hidden="true" inert>
    <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="clearCartTitle" aria-describedby="clearCartText" style="width: min(400px, 100%)">
      <div class="modal-head">
        <div>
          <h3 id="clearCartTitle">Kosongkan Keranjang?</h3>
          <p id="clearCartText">Semua menu dan jumlah pesanan di keranjang akan dihapus.</p>
        </div>
        <button class="btn-close" id="btnCloseClearCart" type="button" aria-label="Tutup konfirmasi kosongkan keranjang">×</button>
      </div>
      <div class="modal-foot">
        <button class="btn-sec-action" id="btnCancelClearCart" type="button">Pertahankan Pesanan</button>
        <button class="btn-danger-action" id="btnConfirmClearCart" type="button">Kosongkan</button>
      </div>
    </div>
  </div>

  <div class="modal-wrap" id="removeCartItemModal" aria-hidden="true" inert>
    <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="removeCartItemTitle" aria-describedby="removeCartItemText" style="width: min(400px, 100%)">
      <div class="modal-head">
        <div>
          <h3 id="removeCartItemTitle">Hapus Menu dari Pesanan?</h3>
          <p id="removeCartItemText">Menu ini akan dihapus dari keranjang.</p>
        </div>
        <button class="btn-close" id="btnCloseRemoveCartItem" type="button" aria-label="Tutup konfirmasi hapus menu">×</button>
      </div>
      <div class="modal-foot">
        <button class="btn-sec-action" id="btnCancelRemoveCartItem" type="button">Batal</button>
        <button class="btn-danger-action" id="btnConfirmRemoveCartItem" type="button">Ya, Hapus</button>
      </div>
    </div>
  </div>

  <div id="toastRoot" aria-live="polite" aria-atomic="true"></div>

    <script src="/assets/catalog/catalog.js?v={{ @filemtime(public_path('assets/catalog/catalog.js')) }}"></script>

</body>

</html>
