@extends('pages.layout')
@section('title', 'Syarat & Ketentuan')
@section('description', 'Syarat dan ketentuan penggunaan platform '.config('platform.name'))
@section('heading', 'Syarat & Ketentuan')
@section('subheading', 'Aturan dasar penggunaan platform katalog menu online dan pemesanan WhatsApp.')

@section('content')
    <article class="doc-article">
        <section>
            <h2>1. Ruang Lingkup Layanan</h2>
            <p>{{ config('platform.name') }} menyediakan perangkat lunak katalog menu online, pencatatan pesanan, dan dashboard pengelola toko. Setiap transaksi jual beli, pembayaran, serta pengiriman pesanan terjadi langsung antara pelanggan dan masing-masing pemilik toko.</p>
        </section>
        <section>
            <h2>2. Akun &amp; Tanggung Jawab Pengelola Toko</h2>
            <ul>
                <li>Pengelola toko bertanggung jawab menjaga kerahasiaan email dan kata sandi dashboard.</li>
                <li>Informasi menu, harga, ketersediaan, jam operasional, dan nomor WhatsApp penerima pesanan wajib diisi secara akurat oleh pemilik toko.</li>
                <li>Konten produk dan transaksi tidak boleh melanggar hukum yang berlaku di Indonesia.</li>
            </ul>
        </section>
        <section>
            <h2>3. Ketersediaan &amp; Penonaktifan Toko</h2>
            <p>Pengelola platform berhak menonaktifkan sementara atau menutup akses toko yang menyalahgunakan sistem, melakukan spam, atau melanggar syarat layanan ini.</p>
        </section>
        <section>
            <h2>4. Perubahan Ketentuan</h2>
            <p>Syarat dan ketentuan ini dapat diperbarui sewaktu-waktu seiring pengembangan fitur platform. Penggunaan layanan secara berkelanjutan dianggap sebagai persetujuan atas pembaruan tersebut.</p>
        </section>
    </article>
@endsection
