# Panduan panel platform

Panel untuk mengelola semua toko: **https://menu.abysoft.my.id/platform**

> Repo ini publik. Jangan menulis email login, kata sandi, atau data pelanggan di file ini.

## Siapa yang bisa masuk

| Akun | Bisa membuka |
|---|---|
| Admin platform (akun admin lama, sebelum versi banyak toko) | `/platform` dan dashboard semua toko |
| Admin toko | `/admin` untuk tokonya sendiri saja |

Jangan bagikan akun admin platform ke pemilik toko.

## Cara masuk

1. Kalau sedang login sebagai admin toko, klik **Keluar** dulu, atau pakai jendela penyamaran.
2. Buka https://menu.abysoft.my.id/platform. Halaman login akan muncul.
3. Masuk dengan email dan kata sandi admin platform.
4. Halaman **Semua toko** terbuka.

## Kalau lupa email atau kata sandi

**Email:** cPanel → phpMyAdmin → database toko → tabel `admins`. Lihat baris dengan `is_platform` bernilai `1`. Biasanya sama dengan `ADMIN_EMAIL` di `.env` server.

**Kata sandi:** cPanel → Terminal, masuk ke folder yang berisi `artisan`, lalu:

```bash
php artisan store:reset-password emailmu@contoh.com
```

Kata sandi baru muncul di baris `Password : ...`. Pastikan baris di atasnya `Toko     : (admin platform)`. Kalau yang muncul nama toko, berarti itu akun toko, dan kata sandi toko itu sudah ikut terganti.

## Membuat toko dari pengajuan

1. Calon pemilik mengisi form pendaftaran di halaman depan.
2. Pengajuannya muncul di `/platform`, bagian **Pengajuan baru**. Belum ada notifikasi, jadi periksa secara berkala.
3. Klik **Chat** untuk menghubungi pendaftar dan menanyakan emailnya. Kalau tidak dilanjutkan, klik **Tutup**.
4. Klik **Buat toko**. Nama, alamat, dan nomor WhatsApp sudah terisi. Periksa lagi, lalu isi email admin.
5. Data login muncul **sekali saja**. Klik **Kirim lewat WhatsApp** atau **Salin pesan untuk pemilik**.

Untuk membuat toko tanpa pengajuan, isi langsung form **Buat toko** di bagian bawah halaman.

### Yang dilakukan pemilik toko setelah itu

- [ ] Masuk lewat https://menu.abysoft.my.id/admin.
- [ ] Mengganti kata sandi di **Pengaturan → Ganti kata sandi**.
- [ ] Memasang logo dan memilih tema.
- [ ] Menambah menu. Toko baru tampil di halaman depan setelah punya minimal satu menu yang tersedia.

## Pekerjaan sehari-hari

| Mau apa | Caranya |
|---|---|
| Membuka dashboard sebuah toko | **Buka dashboard** di baris toko itu |
| Kembali dari dashboard toko | **Kembali ke semua toko** di bagian atas |
| Mereset kata sandi pemilik toko | **Atur → Reset kata sandi** |
| Menambah atau menghapus admin toko | **Atur → Admin toko** |
| Menonaktifkan toko | **Atur → Alamat dan status**, hapus centang **Toko aktif** |
| Mengganti alamat toko | **Atur → Alamat dan status**. Tautan dan kode QR lama tidak jalan lagi |
| Backup database atau mengganti kata sandi sendiri | Tab **Sistem & akun** |
