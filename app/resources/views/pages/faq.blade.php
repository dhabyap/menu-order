@extends('pages.layout')
@section('title', 'Bantuan & FAQ')
@section('description', 'Pertanyaan yang sering diajukan seputar pembuatan halaman menu dan pemesanan WhatsApp di '.config('platform.name'))
@section('heading', 'Bantuan & FAQ')
@section('subheading', 'Jawaban singkat seputar pendaftaran toko, pengelolaan menu, hingga cara pelanggan memesan.')

@section('content')
    <div class="faq-list">
        <article class="faq-item">
            <h2>Bagaimana cara mendaftarkan toko baru?</h2>
            <p>Isi formulir pendaftaran di <a href="{{ route('landing') }}#daftar">halaman depan</a> dengan nama toko, nama pemilik, dan nomor WhatsApp aktif. Tim kami akan menghubungi Anda untuk menyiapkan alamat toko dan akun pengelola.</p>
        </article>
        <article class="faq-item">
            <h2>Bagaimana jika saya lupa kata sandi pengelola?</h2>
            <p>Buka halaman <a href="{{ route('admin.login') }}">Masuk Pengelola</a> lalu klik tautan <strong>Lupa kata sandi?</strong>. Masukkan email pengelola yang terdaftar untuk menerima tautan pengaturan ulang kata sandi.</p>
        </article>
        <article class="faq-item">
            <h2>Apakah alamat toko bisa disembunyikan dari halaman depan?</h2>
            <p>Bisa. Toko tetap dapat dibuka melalui tautan langsung atau kode QR di toko tanpa muncul di direktori halaman depan platform. Hubungi pengelola platform jika ingin menyembunyikan toko dari direktori publik.</p>
        </article>
        <article class="faq-item">
            <h2>Bagaimana alur pesanan pelanggan?</h2>
            <p>Pelanggan memilih produk dan opsi varian di halaman toko, lalu menekan tombol checkout. Rincian pesanan disimpan di dashboard toko dan diteruskan ke WhatsApp toko beserta tautan pelacakan status pesanan.</p>
        </article>
        <article class="faq-item">
            <h2>Apakah harga dan ongkos kirim dihitung otomatis?</h2>
            <p>Ya. Harga produk, biaya tambahan opsi varian, serta ongkos kirim (tarif tetap maupun berbasis jarak) dihitung ulang secara aman di server sebelum pesanan dibuat.</p>
        </article>
    </div>
@endsection
