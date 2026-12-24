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

## Pengaturan `.env` baru (opsional)

| Nama | Kegunaan | Bawaan |
|---|---|---|
| `PLATFORM_NAME` | Nama platform di landing page dan panel | `Menu Abysoft` |
| `STORE_DEFAULT_SLUG` | Toko untuk alamat lama tanpa nama toko | toko pertama |
| `ORDER_LOOKUP_ENABLED` | "Cek pesanan" lewat nomor WhatsApp. Biarkan mati sampai pengiriman kode OTP dibuat | `false` |
