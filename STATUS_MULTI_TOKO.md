# Status Implementasi Multi-Toko

Diperbarui: sesi implementasi F-066 (lanjutan dari `IMPLEMENTASI_MULTI_TOKO.md`).
Sumber kebenaran scope tetap [`feature_list.json`](./feature_list.json).

## Ringkasan

| ID | Fitur | Status | Commit | Test |
| --- | --- | --- | --- | --- |
| F-064 | Fondasi skema multi-toko | ✅ Selesai | `0f7c14a` | `MultiStoreSchemaTest.php` (7 test, 40 assertion) |
| F-065 | Manajemen banyak toko & akun pengelola | ✅ Selesai | `a2ef4f7` | `AdminStoreManagementTest.php` (6 test, 38 assertion) |
| F-066 | Isolasi query & otorisasi admin per toko | ✅ Selesai | `8f41ad7` | `MultiStoreIsolationTest.php` (12 test, 95 assertion) |
| F-067 | Routing katalog & API publik per toko | ⬜ Belum dikerjakan | — | `MultiStoreRoutingTest.php` (belum ada) |
| F-068 | Isolasi storage upload & cache per toko | ⬜ Belum dikerjakan | — | `MultiStoreStorageTest.php` (belum ada) |

Keterangan: ✅ = `passes: true`, 🔄 = `passes: false` tapi kode sudah ditulis, ⬜ = `passes: false` dan belum disentuh.

---

## ✅ Selesai

### F-064 — Fondasi skema multi-toko

**Deskripsi:** tabel `stores` + `admin_store`, kolom `store_id` pada semua tabel tenant, backfill ke toko default.

**Acceptance criteria (semua terpenuhi):**

- Tabel `stores` dan pivot `admin_store` tersedia dengan unique `(admin_id, store_id)`.
- `categories`, `products`, `store_settings`, `orders`, `product_views`, `activity_logs`, `event_logs` punya kolom `store_id` (default 1).
- Unique global lama diganti menjadi per-toko: `(store_id, name)`, `(store_id, slug)`, `(store_id, prototype_id)`; `store_settings` menjadi unique `(store_id, key)`.
- Backfill migration menautkan admin pertama sebagai `owner` toko default.

**Bukti:** `app/tests/Feature/MultiStoreSchemaTest.php` — 7 test / 40 assertion lulus.
**Migrasi:** `2026_12_08_000001_create_stores_table`, `2026_12_08_000002_add_store_id_columns`, `2026_12_08_000003_backfill_default_store`.

### F-065 — Manajemen banyak toko & akun pengelola

**Deskripsi:** buat toko, undang admin, ganti toko aktif dari dashboard.

**Acceptance criteria (semua terpenuhi):**

1. Admin dapat membuat lebih dari satu toko dengan slug unik dan mengelolanya dari dashboard.
2. Admin dapat berpindah toko aktif; sesi menyimpan `active_store_id` dan seluruh halaman dashboard menampilkan toko aktif.
3. Akun admin baru dapat dibuat lewat alur undangan dengan password hashing (`bcrypt`).

**Yang dibangun:**

- `app/Support/ActiveStore.php` — resolver toko aktif berbasis sesi (`SESSION_KEY = 'active_store_id'`).
  `id()` **wajib** di-resolve ulang setiap panggilan (tanpa memoization) karena satu proses PHP bisa melayani banyak request.
- `app/Http/Middleware/EnsureActiveStore.php` (alias `active.store`) — 403 `Akun ini belum terhubung ke toko mana pun.` bila admin tidak tertaut ke toko.
- `app/Http/Controllers/Admin/StoreController.php` — daftar toko, `activate()`, `uniqueSlug()`, `seedSettings()` (18 setting default).
- `app/Http/Controllers/Admin/AdminAccountController.php` — undang admin baru + attach pivot `staff`.
- `config/shop.php` — daftar `reserved_slugs`.
- UI: tab **Toko** (`admin/partials/stores.blade.php`) + store switcher di header (`admin/partials/header.blade.php`, `admin.css`, `admin.js`).
- `app/Support/StoreSettings.php` + `StoreBrand.php` — semua pembacaan `store_settings` lewat helper, tidak ada lagi query global.

**Bukti:** `app/tests/Feature/AdminStoreManagementTest.php` — 6 test / 38 assertion lulus.

---

## 🔄 Sedang dikerjakan

### F-066 — Isolasi query & otorisasi admin per toko

**Acceptance criteria:**

1. Setiap query produk, kategori, order, pengaturan toko, dan log di dashboard difilter berdasarkan `store_id` toko aktif.
2. Admin A tidak dapat membaca atau mengubah data toko B (HTTP 403/404) lewat URL maupun manipulasi ID.
3. Export order dan backup hanya memuat data toko aktif.

**Sudah dikerjakan (kode, belum di-commit):**

| File | Perubahan |
| --- | --- |
| `app/Support/StoreContext.php` | **Baru.** `set()`, `id()`, `current()`, `forget()` — satu pintu "request ini tentang toko mana". |
| `app/Support/StoreBrand.php` | Ditulis ulang jadi wrapper tipis di atas `StoreSettings::forStore(StoreContext::current())`. |
| `app/Support/StoreSettings.php` | `forStore()` default berubah dari `Store::DEFAULT_ID` → `StoreContext::current()`. |
| `app/Services/EventLogger.php` | `resolveStoreId()` → `StoreContext::current()`; `store_id` ditulis di setiap `EventLog::create()`. |
| `app/Models/EventLog.php` | `store_id` masuk `$fillable`. |
| `Admin/ProductController.php` | `store_id` saat insert, `sort_order` per toko, `findProduct()` → 404 lintas toko, `syncCategory()` berbasis `(store_id, slug)`, reorder pakai `Rule::in($ownedIds)`. |
| `Admin/CategoryController.php` | Ctor-inject `ActiveStore`, nama unik per toko, `findCategory()`, merge/reorder/count ter-scope. |
| `Admin/OrderController.php` | Kelima aksi (index, table, show, update, export) ter-scope. |
| `Admin/ActivityLogController.php` | `index` + `systemLog` ter-scope `store_id`. |
| `Console/Commands/BackupDatabase.php` | Opsi `--store`, `dumpSql(?int)`, `tableRows()`, `isTenantTable()`; nama file `backup-store{N}-{timestamp}.sql`. |
| `Admin/BackupController.php` | Listing & download dibatasi `filenamePrefix()` + regex (anti path-traversal & anti toko lain). |
| `routes/web.php` | Route backup meneruskan `--store` toko aktif. |

**Desain resolusi toko (final):**

```php
// app/Support/StoreContext.php
current(): auth('admin')->check() && request()->is('admin', 'admin/*')
    ? ActiveStore::id()   // sesi
    : static::id();       // toko publik (default Store::DEFAULT_ID sampai F-067)
```

Controller admin tetap meng-inject `ActiveStore` dan memanggil `id()` eksplisit, jadi tidak bergantung pada `StoreContext`.

**Keputusan keamanan:** ID milik toko lain dibalas **404** (bukan 403) di controller admin supaya probe tidak bisa mengonfirmasi keberadaan baris toko lain. 403 hanya untuk toko yang tidak dapat diakses pada `EnsureActiveStore` / `StoreController::activate`.

**Selesai:**

- [x] Menulis `app/tests/Feature/MultiStoreIsolationTest.php` (3 acceptance criteria di atas).
- [x] Menjalankan test tersebut + full suite, membandingkan dengan baseline.
- [x] Flip `passes` → `true` di `feature_list.json`.
- [x] Update `claude-progress.txt`.
- [x] Commit `feat(F-066): ...`.

**Bukti:** `app/tests/Feature/MultiStoreIsolationTest.php` — 12 test / 95 assertion lulus.
Full suite: 108 lulus / 24 gagal (516 assertion) — tidak ada regresi terhadap baseline (24 kegagalan pre-existing, lihat catatan bawah).

**Cakupan test:** dashboard hanya menampilkan produk/order/setting toko aktif; produk, kategori, dan order toko lain dibalas 404 (baca maupun ubah) dan ditolak di reorder/merge; nama kategori unik per toko; export CSV dan backup `--store` hanya memuat toko aktif; daftar/download backup toko lain ditolak; admin tanpa toko ditolak 403 dan sesi tidak bisa "ditanam" dengan toko yang bukan haknya.

---

## ⬜ Belum dikerjakan

### F-067 — Routing katalog & API publik per toko

**Scope:** `GET /s/{slug}` dan `/api/s/{slug}/{store-config,products,orders,delivery-quote}`, plus `/track` yang hanya menemukan pesanan toko terkait.

**Acceptance criteria:**

1. `GET /s/{slug}` merender katalog dengan identitas toko, WhatsApp, ongkir, dan jam buka dari toko terkait.
2. Endpoint `/api/s/{slug}/store-config`, `/products`, `/orders`, `/delivery-quote` memproses data toko tersebut secara terpisah.
3. Pelacakan pesanan `/track` hanya menemukan pesanan milik toko yang bersangkutan.

**Rencana:** middleware `ResolveStore` yang memanggil `StoreContext::set($store->id)`; route slug didaftarkan **paling akhir** agar tidak menabrak route statis; test `MultiStoreRoutingTest.php`.

### F-068 — Isolasi storage upload & cache per toko

**Scope:** path file per toko + prefix cache.

**Acceptance criteria:**

1. Foto produk dan logo toko tersimpan di `stores/{store_id}/...`.
2. Cache katalog/store-config memakai key berprefix `store_id` sehingga perubahan toko A tidak tampil di toko B.
3. Menghapus atau mengubah satu toko tidak merusak file maupun cache toko lain.

**Rencana:** helper path `StoreStorage::path($storeId, $sub)` di `ProductController`/`StoreSettingsController`; cache key `store:{id}:...`; test `MultiStoreStorageTest.php`.

---

## Catatan lingkungan & baseline

- Environment: PHP 8.1.10, Laravel 10.50.3, dev DB MySQL `raciktea`, test DB SQLite `:memory:` (`phpunit.xml` memaksa `APP_ENV=testing`, `BCRYPT_ROUNDS=4`, `CACHE_DRIVER=array`, `SESSION_DRIVER=array`).
- **Baseline kegagalan pre-existing: 25 gagal / 95 lulus (421 assertion).** Penyebabnya test admin lama memakai `actingAs(User::factory()->create())` pada guard `web`, bukan guard `admin`. Kegagalan ini **tidak boleh** "diperbaiki" dalam rangkaian fitur multi-toko:
  `AdminActivityLogTest` (3), `AdminCatalogTest` (3), `AdminCategoryReorderTest` (2), `AdminOrderDetailTest` (3), `AdminOrderProcessingTest` (8), `AdminProductReorderTest` (2), `EventLogTest` (2), `StoreHoursTest` (1).
- Hanya `AdminAuthenticationTest` dan `AdminStoreManagementTest` yang sudah memakai pola benar: `Admin::create(...)` + `actingAs($admin, 'admin')`. Pola ini yang dipakai untuk test multi-toko berikutnya.
- `feature_list.json` adalah sumber kebenaran URL: memakai `/s/{slug}` (bukan `/{slug}` seperti di `IMPLEMENTASI_MULTI_TOKO.md`).
