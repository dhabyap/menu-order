# Panduan memasang versi baru di server

Untuk pembaruan dari versi satu toko ke versi banyak toko (branch `redesign`). Ikuti urut dari atas. Toko tertutup sementara di langkah 3 sampai 5.

> Repo ini publik. Jangan menulis kata sandi, isi `.env`, atau data pelanggan di file ini.

## 1. Backup

- **Database:** phpMyAdmin → pilih database → **Export** → **Go**. Ukurannya harus sekitar 5 MB, bukan beberapa KB. Jangan mengandalkan backup lama dari dashboard, karena isinya kosong.
- **File:** File Manager → folder aplikasi → **Compress**, lalu unduh.

## 2. Buat file zip di komputer

```bash
cd /Users/dhaby/Documents/Projects/menu
git archive --format=zip -o ~/Downloads/menu-update.zip redesign:app
```

Zip ini tidak berisi `.env`, foto menu, atau folder `vendor`, jadi milik server tidak tertimpa. Jangan mengunggah folder `app` langsung dari Finder.

## 3. Tutup toko sementara

Buka **Terminal** di cPanel, lalu masuk ke folder aplikasi (yang berisi file `artisan`):

```bash
php artisan down
```

## 4. Upload dan ekstrak

1. Upload `menu-update.zip` ke folder yang berisi `artisan`.
2. **Extract**, dan izinkan menimpa file lama. Jangan hapus folder lamanya.
3. Kalau isi folder `public` di hosting ada di tempat terpisah (misalnya `public_html`), salin juga `assets`, `css`, dan `fonts` ke sana. Jangan timpa `index.php`.

## 5. Jalankan migrasi

```bash
php artisan migrate --force
php artisan optimize:clear
php artisan up
```

Tiga migrasi ini harus selesai:

- `2026_12_23_000001_add_stores`: data lama masuk ke toko Chagow.
- `2026_12_24_000001_add_platform_admins`: admin lama menjadi admin platform.
- `2026_12_24_000002_set_up_chagow`: membuat akun dan tema Chagow.

## 6. Periksa hasilnya

- [ ] `https://menu.abysoft.my.id/` menampilkan landing page.
- [ ] `https://menu.abysoft.my.id/chagow` menampilkan 13 menu lengkap dengan fotonya.
- [ ] Login akun admin lama masuk ke `/platform`.
- [ ] Login `chagow@abysoft.my.id` berhasil, dan pesanan lamanya ada. Kata sandi awalnya diberikan terpisah.
- [ ] Pesanan percobaan masuk ke dashboard yang sedang terbuka, dan bunyinya keluar setelah layar disentuh sekali.

## 7. Setelah semuanya aman

- [ ] Ganti kata sandi Chagow di **Pengaturan → Ganti kata sandi**.
- [ ] Buat kode QR dari dashboard yang live (**Ringkasan → Kode QR**), bukan dari komputer sendiri.
- [ ] Ganti tautan di bio dan QR lama ke `https://menu.abysoft.my.id/chagow`.
- [ ] Hapus `menu-update.zip` dari server.
- [ ] Kosongkan `ADMIN_PASSWORD` di `.env` server kalau login admin lama sudah terbukti jalan tanpa itu. Selama masih terisi, kata sandi itu tetap berlaku untuk akun `ADMIN_EMAIL`. Setelahnya jalankan `php artisan optimize:clear`.

## Kalau ada masalah

| Masalah | Yang dilakukan |
|---|---|
| Migrasi menampilkan error | Jangan diulang. Biarkan toko tertutup dan simpan pesan errornya. |
| Tampilan masih yang lama | Jalankan `php artisan optimize:clear`, lalu buka lewat jendela penyamaran. |
| Chagow lupa kata sandi | **Panel platform → Chagow → Atur → Reset kata sandi**. |
| Admin platform lupa kata sandi | Jalankan `php artisan store:reset-password email@admin` di Terminal. |

### Kembali ke versi lama

1. Ekstrak backup folder aplikasi.
2. Kosongkan database, lalu impor backup SQL lewat phpMyAdmin.
3. Jalankan:

   ```bash
   php artisan optimize:clear
   php artisan up
   ```

## Pengaturan `.env` SaaS & Integrasi Produksi

| Nama | Kegunaan | Bawaan |
|---|---|---|
| `PLATFORM_NAME` | Nama platform di landing page dan panel | `WarungLink` |
| `PLATFORM_DOMAIN` | Domain dasar tautan toko di panel & onboarding | `http://127.0.0.1:8000` |
| `PLATFORM_TRIAL_DAYS` | Durasi masa percobaan paket Pro untuk toko baru (hari) | `14` |
| `STORE_DEFAULT_SLUG` | Toko untuk alamat lama tanpa nama toko | toko pertama |
| `ORDER_LOOKUP_ENABLED` | "Cek pesanan" lewat nomor WhatsApp. Aktifkan hanya jika endpoint OTP siap | `false` |
| `BILLING_GATEWAY` | Gateway langganan: `demo`, `midtrans`, atau `xendit` | `demo` |
| `BILLING_SANDBOX` | Mode sandbox payment gateway (`true` untuk uji coba, `false` untuk live) | `true` |
| `BILLING_WEBHOOK_SECRET` | Secret HMAC header `X-Billing-Signature` untuk webhook generik / demo | kosong |
| `MIDTRANS_SERVER_KEY` | Server Key Midtrans Snap (wajib jika `BILLING_GATEWAY=midtrans`) | kosong |
| `MIDTRANS_CLIENT_KEY` | Client Key Midtrans Snap (wajib jika `BILLING_GATEWAY=midtrans`) | kosong |
| `XENDIT_SECRET_KEY` | Secret API Key Xendit Invoice (wajib jika `BILLING_GATEWAY=xendit`) | kosong |
| `XENDIT_CALLBACK_TOKEN` | Verification Token `X-CALLBACK-TOKEN` Xendit (wajib jika `BILLING_GATEWAY=xendit`) | kosong |
| `WHATSAPP_OTP_ENDPOINT` | Endpoint HTTP pengirim OTP WhatsApp untuk fitur Cek Pesanan | kosong |
| `WHATSAPP_OTP_TOKEN` | Bearer token untuk `WHATSAPP_OTP_ENDPOINT` | kosong |

### Cek kesiapan sebelum deploy

Jalankan perintah diagnostik bawaan untuk memastikan environment, migrasi, storage link, email, billing gateway, dan WhatsApp OTP siap:

```bash
php artisan saas:check
# Untuk validasi ketat sebelum production (warning dianggap gagal):
php artisan saas:check --strict
```

Arahkan webhook payment gateway Anda ke:

- `POST https://domain-anda.com/api/billing/webhook`
  - **Midtrans**: gunakan Notification URL ini; verifikasi otomatis memakai SHA-512 `signature_key`.
  - **Xendit**: gunakan Invoice Callback URL ini dengan header `X-CALLBACK-TOKEN`.
  - **Generik / Demo**: gunakan header `X-Billing-Signature` (HMAC-SHA256 dari `BILLING_WEBHOOK_SECRET`).
