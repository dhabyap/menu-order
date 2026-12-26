<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <title>{{ config('platform.name') }}: katalog online, pesanan masuk WhatsApp</title>
    <meta name="description" content="Halaman katalog dan menu online untuk toko, kafe, dan UMKM. Pelanggan pilih sendiri, pesanannya masuk rapi ke WhatsApp dan dashboard toko.">
    <meta property="og:title" content="{{ config('platform.name') }}: katalog online, pesanan masuk WhatsApp">
    <meta property="og:description" content="Pelanggan pilih sendiri, pesanannya masuk rapi ke WhatsApp dan dashboard toko.">
    <meta property="og:url" content="{{ url('/') }}">
    <link rel="preload" href="/fonts/BagelFatOne.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/css/fonts.css">
    <link rel="stylesheet" href="/assets/landing/landing.css?v={{ @filemtime(public_path('assets/landing/landing.css')) }}">
</head>
<body>
    <a class="resume" id="resume" hidden></a>

    <header class="nav wrap">
        <a class="logo" href="/">{{ config('platform.name') }}</a>
        <nav aria-label="Navigasi utama">
            <a href="#gaya">Gaya</a>
            <a href="#cara">Cara kerja</a>
            @if($stores->isNotEmpty())<a href="#toko">Toko</a>@endif
            <a href="{{ route('pages.pricing') }}">Harga</a>
            <a href="{{ route('pages.faq') }}">Bantuan</a>
            <a class="login" href="{{ route('admin.login') }}">Masuk</a>
        </nav>
    </header>

    <main>
        <section class="hero wrap">
            <div class="banner">
                <h1><span class="l1">Katalog online.</span> <span class="l2">Pesanan</span> <span class="l3">WhatsApp.</span></h1>
            </div>
            <div class="hero-row">
                <div class="hero-text">
                    <p>Bikin halaman katalog untuk usahamu. Pelanggan pilih produk dan varian sendiri, kamu terima pesanan yang sudah lengkap dengan alamat dan totalnya.</p>
                    <a class="btn" href="{{ route('register') }}">Buat toko gratis</a>
                    <a class="btn btn-plain" href="#harga">Lihat pilihan paket</a>
                </div>
                <img class="phone" src="/assets/landing/ceria.webp" width="600" height="1231" alt="Contoh tampilan halaman katalog toko di ponsel">
                <figure class="chat">
                    <figcaption>Yang masuk ke WhatsApp toko</figcaption>
                    <div class="bubble">
                        <b>PESANAN BARU - Toko Contoh</b><br>
                        Nama: <b>Rani</b><br>
                        Layanan: <b>Antar</b><br>
                        <br>
                        1. <b>Produk Unggulan</b> (x2) - 30.000<br>
                        2. <b>Paket Spesial (Varian M)</b> (x1) - 25.000<br>
                        <span class="dim">Catatan: bungkus terpisah</span><br>
                        <br>
                        <b>Total: 55.000</b>
                        <time>10.24</time>
                    </div>
                </figure>
            </div>
        </section>

        @if($stores->isNotEmpty())
        <section class="stores" id="toko">
            <div class="wrap">
                <h2>Toko yang sudah bergabung.</h2>
                <ul>
                    @foreach($stores as $store)
                        <li><a href="{{ $store['url'] }}">
                            @if($store['logo'])<img src="{{ $store['logo'] }}" alt="" width="64" height="64">@else<span class="initial" aria-hidden="true">{{ mb_substr($store['name'], 0, 1) }}</span>@endif
                            <span><strong>{{ $store['name'] }}</strong>@if($store['tagline'])<small>{{ $store['tagline'] }}</small>@endif</span>
                        </a></li>
                    @endforeach
                </ul>
            </div>
        </section>
        @endif

        <section class="styles wrap" id="gaya">
            <h2>Satu katalog, tiga gaya.</h2>
            <p class="lead">Strukturnya sama, yang beda cuma tampilannya. Pilih satu tema, pasang warna dan logomu, dan ganti lagi kapan saja.</p>
            <div class="phones">
                <figure><img src="/assets/landing/ceria.webp" width="600" height="1231" loading="lazy" alt="Tema Ceria: latar cerah dengan tipografi tebal"><figcaption><strong>Ceria</strong>Tegas dan berenergi. Pas untuk brand kasual &amp; UMKM.</figcaption></figure>
                <figure><img src="/assets/landing/butik.webp" width="600" height="1231" loading="lazy" alt="Tema Butik: foto besar dengan huruf tipis"><figcaption><strong>Butik</strong>Tenang, lapang, dan rapi. Pas untuk butik, kafe &amp; artisan.</figcaption></figure>
                <figure><img src="/assets/landing/malam.webp" width="600" height="1231" loading="lazy" alt="Tema Malam: latar gelap dengan foto penuh"><figcaption><strong>Malam</strong>Gelap, fotonya yang bicara. Pas untuk brand visual &amp; malam.</figcaption></figure>
            </div>
        </section>

        <section class="how" id="cara">
            <div class="wrap">
                <h2>Dari lihat katalog sampai pesanan masuk.</h2>
                <ol>
                    <li><strong>Sebar tautan tokomu</strong>Taruh di bio Instagram, status WhatsApp, atau kode QR di toko.</li>
                    <li><strong>Pelanggan pilih sendiri</strong>Varian, jumlah, catatan, ambil di toko atau diantar. Totalnya langsung kelihatan.</li>
                    <li><strong>Kamu tinggal konfirmasi</strong>Pesanan tersimpan di dashboard, lalu pelanggan mengirim rinciannya ke WhatsApp-mu.</li>
                </ol>
            </div>
        </section>

        <section class="extras wrap">
            <h2>Yang biasanya bikin repot, sudah diurus.</h2>
            <dl>
                <div><dt>Stok habis</dt><dd>Tandai habis dengan satu tombol. Langsung hilang dari halaman toko.</dd></div>
                <div><dt>Jam buka</dt><dd>Di luar jam buka, pelanggan tidak bisa mengirim pesanan.</dd></div>
                <div><dt>Ongkir</dt><dd>Tarif tetap atau dihitung dari jarak ke alamat pelanggan.</dd></div>
                <div><dt>"Pesanan saya sampai mana?"</dt><dd>Setiap pesanan punya tautan status sendiri.</dd></div>
                <div><dt>Produk andalan</dt><dd>Produk yang paling laku otomatis diberi tanda terlaris.</dd></div>
                <div><dt>Rekap</dt><dd>Unduh semua pesanan sebagai CSV, lalu buka di Excel.</dd></div>
            </dl>
        </section>

        <section class="pricing wrap" id="harga">
            <h2>Mulai gratis, upgrade kalau butuh.</h2>
            <p class="lead">Semua toko langsung dapat halaman menu online, keranjang, dan checkout WhatsApp. <a href="{{ route('pages.pricing') }}">Lihat detail paket →</a></p>
            <div class="pricing-grid">
                @foreach(config('plans') as $plan)
                    <article class="plan-card @if($plan['popular']) is-popular @endif">
                        <div class="plan-head">
                            <span class="plan-badge">{{ $plan['badge'] }}</span>
                            <h3>{{ $plan['name'] }}</h3>
                            <p class="plan-price"><strong>{{ $plan['price_label'] }}</strong><span>{{ $plan['period'] }}</span></p>
                            <p class="plan-desc">{{ $plan['description'] }}</p>
                        </div>
                        <ul class="plan-features">
                            @foreach($plan['features'] as $feature)
                                <li>{{ $feature }}</li>
                            @endforeach
                        </ul>
                        <a class="btn plan-cta" href="{{ route('register', ['plan' => $plan['id']]) }}">{{ $plan['cta'] }}</a>
                    </article>
                @endforeach
            </div>
        </section>

        <section class="apply" id="daftar">
            <div class="wrap">
                <div>
                    <h2>Butuh dibantu tim kami?</h2>
                    <p>Atau langsung <a href="{{ route('register') }}" style="color:#ffce1f;font-weight:700;">buat toko sendiri sekarang</a>. Kalau mau dibantu setup, isi tiga hal ini dan kami hubungi lewat WhatsApp.</p>
                </div>
                @if(session('applied'))
                    <div class="done" role="status"><strong>Sip, {{ session('applied') }} sudah tercatat.</strong>Kami akan menghubungimu lewat WhatsApp.</div>
                @else
                <form method="post" action="{{ route('landing.apply') }}">
                    @csrf
                    @if($errors->any())<p class="error" role="alert">{{ $errors->first() }}</p>@endif
                    <label for="store_name">Nama toko</label>
                    <input id="store_name" name="store_name" required maxlength="120" autocomplete="organization" value="{{ old('store_name') }}">
                    <label for="owner_name">Namamu</label>
                    <input id="owner_name" name="owner_name" required maxlength="120" autocomplete="name" value="{{ old('owner_name') }}">
                    <label for="whatsapp">Nomor WhatsApp</label>
                    <input id="whatsapp" name="whatsapp" required maxlength="20" inputmode="tel" autocomplete="tel" placeholder="081234567890" value="{{ old('whatsapp') }}">
                    <label for="note">Jualan apa? <span>(boleh dikosongkan)</span></label>
                    <textarea id="note" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea>
                    <div class="trap" aria-hidden="true"><label for="website">Jangan diisi</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>
                    <button class="btn" type="submit">Kirim pendaftaran</button>
                </form>
                @endif
            </div>
        </section>
    </main>

    <footer class="wrap">
        <span>{{ config('platform.name') }}, {{ now()->year }}</span>
        <nav class="footer-links" aria-label="Tautan informasi">
            <a href="{{ route('pages.pricing') }}">Harga</a>
            <a href="{{ route('pages.faq') }}">Bantuan &amp; FAQ</a>
            <a href="{{ route('pages.terms') }}">Syarat &amp; Ketentuan</a>
            <a href="{{ route('pages.privacy') }}">Kebijakan Privasi</a>
            <a href="{{ route('admin.login') }}">Masuk pengelola toko</a>
        </nav>
    </footer>

    <script>
        // Customers who ordered before land here instead of in their store.
        (() => {
            let store = null;
            try {
                store = JSON.parse(localStorage.getItem('last_store'));
                if (!store && (localStorage.getItem('racik_prof_v2') || localStorage.getItem('racik_cart_v3'))) store = @json($stores->isNotEmpty() ? ['name' => $stores->first()['name'], 'path' => parse_url($stores->first()['url'], PHP_URL_PATH)] : null);
            } catch {}
            if (!store || typeof store.name !== 'string' || !/^\/[a-z0-9-]+$/.test(store.path || '')) return;
            const link = document.getElementById('resume');
            link.href = store.path;
            link.textContent = `Mau pesan lagi di ${store.name}? Buka menunya →`;
            link.hidden = false;
        })();
    </script>
</body>
</html>
