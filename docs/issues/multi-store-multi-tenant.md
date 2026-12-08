# Issue: Dukungan Multi-Toko (Multi-Tenant) & Banyak Akun Pengelola

**Status:** Draft / Usulan Fitur Baru
**Target:** Ekspansi dari single-store menjadi multi-store (`feature_list.json` kandidat `F-064+`)

---

## 1. Latar Belakang

Saat ini aplikasi dirancang untuk **satu toko** dan **satu akun admin utama**:
- Identitas toko disimpan global di tabel `store_settings` (`key` sebagai primary key tanpa `store_id`).
- Tabel `categories`, `products`, `orders`, `product_views`, `activity_logs`, dan `event_logs` belum memiliki pemisah `store_id`.
- Autentikasi di tabel `admins` belum terhubung ke kepemilikan toko tertentu, dan belum ada alur pembuatan toko baru.
- Route katalog (`/`), API (`/api/store-config`, `/api/products`, `/api/orders`, dll.), serta dashboard (`/admin/*`) mengasumsikan hanya ada satu toko aktif.

Kebutuhan baru: **pengguna dapat membuat banyak toko, tidak terbatas hanya 1 akun / 1 toko.**

---

## 2. Tujuan

1. Mendukung banyak toko terpisah dalam satu aplikasi Laravel + database yang sama.
2. Mendukung banyak akun pengelola (`admins`), di mana satu akun dapat membuat/mengelola satu atau beberapa toko.
3. Menjamin isolasi penuh data antar toko (menu, kategori, pengaturan, logo, foto produk, pesanan, log).
4. Mempertahankan tampilan UI katalog dan dashboard sesuai `menu-order-prototype.html` untuk setiap toko.

---

## 3. Perubahan Arsitektur yang Diusulkan

### 3.1 Skema Database

1. **Tabel `stores` (baru)**
   - `id`, `name`, `slug` (unik), `owner_admin_id` (FK ke `admins.id`), `is_active` (boolean), `timestamps`.
2. **Tabel pivot `admin_store` (baru, opsional jika 1 toko bisa dikelola >1 admin)**
   - `admin_id`, `store_id`, `role` (`owner` | `staff`), `timestamps`.
   - Memungkinkan 1 akun membuat banyak toko dan berpindah antar toko.
3. **Penambahan `store_id` (FK ke `stores.id`) pada tabel terkait**
   - `store_settings`: ubah primary key dari `key` menjadi composite unique `(store_id, key)`.
   - `categories`: tambah `store_id`; ubah constraint unik `name` dan `slug` menjadi unik per toko `(store_id, name)`, `(store_id, slug)`.
   - `products`: tambah `store_id`; `prototype_id` unik per toko `(store_id, prototype_id)`.
   - `orders`: tambah `store_id`; `code` tetap unik global atau `(store_id, code)`.
   - `product_views`, `activity_logs`, `event_logs`: tambah `store_id` (nullable untuk log sistem global).
4. **Migrasi Backfill**
   - Membuat 1 record default di `stores` untuk data toko yang sudah ada, lalu mengaitkan seluruh baris lama ke `store_id` tersebut agar tidak ada breaking change saat upgrade.

### 3.2 Routing & Resolusi Toko (Tenant)

- **Katalog Pelanggan:**
  - Path berbasis slug: `GET /s/{store:slug}` dan pelacakan `GET /s/{store:slug}/track/{token}`.
  - API publik berbasis toko: `/api/s/{store:slug}/store-config`, `/api/s/{store:slug}/products`, `/api/s/{store:slug}/orders`, `/api/s/{store:slug}/delivery-quote`, dll.
  - Route `/` dapat menampilkan direktori daftar toko aktif atau mengarah ke toko default (perlu diputuskan).
- **Dashboard Pengelola:**
  - Menyimpan `active_store_id` di session admin.
  - Endpoint daftar toko milik admin, buat toko baru (`POST /admin/stores`), dan ganti toko aktif (`POST /admin/stores/{store}/switch`).
  - Middleware verifikasi kepemilikan/akses toko pada semua route `/admin/*`.

### 3.3 Isolasi Layanan & Penyimpanan

- `StoreBrand`, `StoreHours`, `OrderService`, `DeliveryQuoteService`, `StoreConfigController`, `OrderLookupController`: wajib menerima konteks `Store` / `store_id` (hindari query global `DB::table('store_settings')` tanpa filter `store_id`).
- `ProductImageService`: pisahkan direktori upload per toko, misalnya `stores/{store_id}/products/...` dan `stores/{store_id}/logo/...`.
- Cache key (jika caching aktif): sertakan `store_id` di prefix key agar cache toko A tidak bocor ke toko B.

### 3.4 Keamanan & Otorisasi

- Setiap aksi admin (lihat/tambah/ubah/hapus produk, kategori, order, export, pengaturan toko) harus memverifikasi bahwa resource dimiliki oleh `active_store_id` dan admin berhak mengakses toko tersebut.
- Registrasi akun admin & pembuatan toko baru dilindungi validasi, password hashing, CSRF, dan rate limiting.

---

## 4. Rencana Pemecahan Fitur (Kandidat `feature_list.json`)

| ID Kandidat | Deskripsi Singkat | Kriteria Penerimaan Utama |
|---|---|---|
| **F-064** | Skema multi-store (`stores`, `admin_store`, `store_id`) + migrasi backfill data lama | Tabel `stores` tersedia; seluruh tabel katalog/order terikat `store_id`; data lama tetap utuh |
| **F-065** | Registrasi akun pengelola & manajemen banyak toko (buat toko, switch toko aktif) | Admin dapat daftar/login, membuat >1 toko dengan slug unik, dan berpindah toko di dashboard |
| **F-066** | Isolasi query & otorisasi admin per toko (`active_store_id` middleware + policy) | Admin A tidak dapat membaca/mengubah produk, kategori, order, atau setting milik toko B (HTTP 403/404) |
| **F-067** | Routing katalog & API publik per toko (`/s/{slug}` & `/api/s/{slug}/...`) | Setiap toko punya URL katalog, menu, WhatsApp, ongkir, jam buka, dan checkout order terpisah |
| **F-068** | Isolasi storage upload gambar/logo & cache per toko | Upload foto produk dan logo tersimpan di path terpisah per `store_id`; hapus toko/file tidak mengganggu toko lain |

---

## 5. Keputusan yang Perlu Disepakati Sebelum Implementasi

1. **Akses halaman utama (`/`):** apakah `/` menjadi halaman daftar/direktori semua toko, landing page buat toko, atau redirect ke toko default?
2. **Pembuatan akun baru:** apakah registrasi pengelola baru terbuka untuk umum (`/admin/register`), atau hanya dibuat oleh super-admin / undangan?
3. **Format URL toko:** cukup pakai path (`/s/{slug}`) agar aman di shared hosting, atau butuh dukungan custom domain / subdomain (`{slug}.domain.com`)?
4. **Batasan jumlah toko:** apakah 1 akun bebas membuat toko tanpa batas, atau ada kuota maksimal per akun?
5. **Kolaborasi toko:** apakah 1 toko hanya dimiliki 1 akun (`owner`), atau bisa mengundang akun staf lain?
