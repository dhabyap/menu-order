# Analisa Kesiapan SaaS — Proyek `menu`

Dokumen ini menganalisa kondisi aktual proyek `/Users/dhaby/Documents/Projects/menu` (aplikasi Laravel 10 multi-toko untuk katalog menu & pemesanan WhatsApp) dibandingkan dengan standar website **SaaS (Software as a Service)** yang siap dipasarkan dan dikelola secara mandiri oleh tenant.

---

## 1. Ringkasan Kondisi Saat Ini (Yang Sudah Ada)

Berbeda dari versi awal single-store, proyek `menu` **sudah memiliki fondasi multi-tenant yang solid**, meliputi:

- **Isolasi Data Multi-Toko (`stores` & `CurrentStore`):**
  - Tabel `stores` (`slug`, `name`, `active`) serta kolom `store_id` pada `categories`, `products`, `orders`, `admins`, `store_settings` (primary key `(store_id, key)`), `activity_logs`, dan `event_logs` (`2026_12_23_000001_add_stores.php`).
  - Middleware `ResolveStore` untuk storefront publik (`/{store}` dan `/{store}/api/*`) serta `ResolveAdminStore` untuk mengunci dashboard `/admin` ke toko milik admin yang login, lengkap dengan proteksi `_store` agar tab yang berpindah toko tidak menimpa data toko lain.
- **Landing Page Platform (`GET /`):**
  - Halaman depan (`LandingController` & `landing.blade.php`) sudah menampilkan value proposition, preview 3 tema katalog (*Ceria*, *Butik*, *Malam*), direktori toko aktif (`#toko`), cara kerja, dan formulir pendaftaran toko (`POST /daftar` → `store_applications`) lengkap dengan honeypot dan rate limiter.
- **Panel Platform Admin (`/platform`):**
  - Role `is_platform` di tabel `admins` (`2026_12_24_000001_add_platform_admins.php`) dengan middleware `platform.admin`.
  - Mengelola pengajuan masuk (`store_applications`), membuat toko & akun admin dengan password acak (`StoreProvisioner`), impersonation ke dashboard toko (`Buka dashboard`), reset password/tambah/hapus admin toko, toggle `active` toko, ubah `slug`, serta backup database & error log di `/platform/system`.
- **Dashboard Toko (`/admin`) & Katalog Pelanggan (`/{store}`):**
  - Ringkasan analitik 14 hari + antrean pesanan + menu terlaris (`StoreOverview`), manajemen produk & opsi racikan, manajemen kategori, order tracking (`/track/{token}`), export CSV, serta ubah email/password admin yang sedang login (`AccountController`).

---

## 2. Yang Masih Kurang Sebagai Website SaaS

### A. Monetisasi, Paket Langganan & Billing (Prioritas Tinggi)
Saat ini belum ada mekanisme bisnis/pendapatan SaaS sama sekali:
1. **Belum ada Tabel & Konsep Paket (`plans`, `subscriptions`, `invoices`):**
   - Di tabel `stores`, status toko hanya berupa boolean `active` tanpa informasi paket (mis. *Gratis / Starter / Pro*), masa *free trial*, tanggal jatuh tempo, atau riwayat tagihan.
2. **Belum ada Halaman Harga (Pricing) di Landing Page:**
   - `Store::RESERVED_SLUGS` sudah mencadangkan slug `harga`, namun `landing.blade.php` dan `routes/web.php` belum memiliki bagian atau halaman paket & perbandingan harga.
3. **Belum ada Pembatasan Fitur / Kuota (Feature Gating):**
   - Semua toko mendapat akses penuh tanpa batas jumlah produk, jumlah order per bulan, pilihan tema (*Ceria*, *Butik*, *Malam*), atau fitur export CSV.
4. **Belum ada Integrasi Payment Gateway:**
   - Belum ada pembayaran langganan otomatis untuk pemilik toko (mis. Midtrans, Xendit, atau QRIS) beserta webhook untuk perpanjangan otomatis, *grace period*, atau suspensi otomatis saat masa aktif habis.

### B. Self-Service Onboarding & Manajemen Akun Mandiri (Prioritas Tinggi)
1. **Onboarding Masih Manual (*Concierge-only*):**
   - Form `POST /daftar` hanya mencatat ke `store_applications`. Pemilik platform harus mengecek `/platform` secara manual (seperti dicatat di `docs/PANDUAN-PLATFORM.md`: *"Belum ada notifikasi, jadi periksa secara berkala"*), chat WhatsApp manual untuk menanyakan email, lalu klik **Buat toko**.
   - Untuk skala SaaS, calon pemilik toko seharusnya bisa **daftar mandiri** (isi nama toko, slug, email, password, nomor WA) → verifikasi email/OTP → langsung masuk ke dashboard toko tanpa menunggu admin platform.
2. **Belum ada Lupa / Reset Password Mandiri:**
   - `AccountController` hanya mendukung ganti password ketika sudah login. Jika pemilik toko lupa password, satu-satunya cara adalah meminta admin platform mereset lewat `/platform` atau CLI `php artisan store:reset-password`. Alur *Forgot Password* via email belum tersedia di `routes/web.php`.
3. **Belum ada Notifikasi Otomatis (Email / WhatsApp):**
   - Tidak ada notifikasi otomatis ke admin platform saat ada pengajuan baru, maupun ke pemilik toko terkait kredensial, status langganan/trial, atau pengingat perpanjangan.

### C. Kesiapan Multi-User & Organisasi di Level Toko (Prioritas Menengah)
1. **Pengelolaan Staff Belum Bisa Dilakukan Pemilik Toko:**
   - `Platform\StoreController` memang sudah mendukung lebih dari satu admin per toko (`addAdmin`), tetapi pemilik toko belum bisa mengundang, melihat, atau menghapus staffnya sendiri dari dalam `/admin`.
2. **Belum ada Role / Hak Akses (RBAC) di dalam Toko:**
   - Semua admin toko memiliki akses setara. Dalam praktik F&B/UMKM, dibutuhkan pemisahan peran seperti **Owner** (akses pengaturan toko, nomor WhatsApp, akun) vs **Kasir / Staff** (hanya memproses pesanan dan mengubah status menu tersedia/habis).

### D. Temuan Teknis & Skalabilitas Multi-Tenant (Prioritas Menengah)
Berdasarkan penelusuran kode langsung:
1. **Pengiriman OTP Cek Pesanan Belum Terhubung ke Channel Pengiriman (`OrderLookupController.php`):**
   - Di `app/Http/Controllers/Api/OrderLookupController.php`, endpoint `requestOtp` belum mengirim kode OTP ke WhatsApp gateway di environment `production` (terdapat catatan komentar bahwa *delivery channel* belum tersedia, dan kode OTP hanya dikembalikan di response saat `local`/`testing`).
2. **Query `ProductView` Belum Dibatasi `store_id` (`ProductController.php` & `ProductView.php`):**
   - Di `app/Http/Controllers/Api/ProductController.php`, method `viewsByProductId()` mengagregasi `ProductView::where('view_date', ...)` ke seluruh tabel tanpa filter `store_id`. Saat jumlah toko dan produk bertambah, query ini memindai data lintas seluruh tenant.
3. **Skalabilitas Panel `/platform` (`Platform\StoreController::index`):**
   - Daftar toko (`Store::orderBy('id')->get()`) belum menggunakan **pagination, pencarian, maupun filter status**, dan agregasi order masih dijalankan sekaligus untuk seluruh toko. Ini akan melambat ketika jumlah tenant mencapai puluhan/ratusan.
4. **Direktori Landing Page (`LandingController::index`):**
   - Halaman depan menampilkan **seluruh** toko aktif yang punya produk tersedia tanpa batas jumlah atau opsi privasi (*unlisted*). Beberapa merchant SaaS mungkin tidak ingin tokonya dipajang di direktori publik kompetitor, atau halaman depan akan menjadi sangat panjang.
5. **Isolasi Backup & Hapus Toko:**
   - `SystemController` hanya menyediakan backup SQL seluruh database untuk admin platform. Belum ada export data lengkap per toko bagi tenant, maupun fitur hapus/arsip toko beserta pembersihan file gambar (`storage`) milik toko tersebut.

### E. Trust, Legal, & Nilai Tambah Produk (Prioritas Pendukung)
1. **Halaman Legal, Bantuan, & Demo:**
   - `Store::RESERVED_SLUGS` sudah mencadangkan `bantuan`, `tentang`, `demo`, dan `harga`, namun halamannya belum dibuat. Website SaaS yang menerima pendaftaran publik dan data pelanggan memerlukan **Syarat & Ketentuan (Terms of Service)**, **Kebijakan Privasi (Privacy Policy)**, serta halaman **Bantuan/FAQ**.
2. **Custom Subdomain / Custom Domain:**
   - Saat ini alamat toko menggunakan path (`domain.com/{slug}`). Dukungan subdomain (`{slug}.domain.com`) atau *custom domain* untuk paket berbayar akan meningkatkan nilai jual profesional bagi merchant.
3. **Opsional — Pembayaran Pelanggan di Storefront:**
   - Checkout pelanggan masih mengandalkan redirect WhatsApp (`wa.me`) tanpa pembayaran otomatis. Menyediakan integrasi **QRIS / Payment Link** (mis. khusus paket Pro) akan menjadi pembeda kuat dibanding sekadar link menu biasa.
4. **Status Test Baseline (`claude-progress.txt`):**
   - Perlu memastikan seluruh test suite (`php artisan test`) dalam kondisi hijau dan memperluas test mencakup skenario billing, onboarding mandiri, dan isolasi kuota.

---

## 3. Rekomendasi Urutan Eksekusi (Roadmap Bertahap)

| Fase | Fokus Utama | Deliverable Kunci |
|---|---|---|
| **Fase 1 — Kelengkapan Akun & Stabilitas** | Perbaiki celah teknis & kemandirian akun dasar | Forgot/Reset Password admin toko; filter `store_id`/join toko pada `ProductView`; pagination & search di `/platform`; opsi *tampil di landing* pada `stores`; halaman Terms, Privacy & FAQ. |
| **Fase 2 — Self-Service Onboarding** | Calon merchant bisa buka toko sendiri | Form registrasi buat toko langsung (`Register` + pilih slug + buat toko otomatis), verifikasi email/WA, notifikasi otomatis, dan halaman **Harga** di `/`. |
| **Fase 3 — Paket & Billing SaaS** | Monetisasi platform | Tabel `plans`, `subscriptions`, `invoices`; masa *free trial* otomatis; *feature/quota gating* (limit produk/order/tema); integrasi payment gateway + webhook perpanjangan. |
| **Fase 4 — Tim Toko & Ekspansi** | Skala bisnis merchant | Manajemen staff & role (*Owner* vs *Kasir*) di `/admin`, pengiriman OTP WhatsApp sungguhan untuk order lookup, serta dukungan subdomain / custom domain. |
