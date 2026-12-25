@extends('pages.layout')
@section('title', 'Kebijakan Privasi')
@section('description', 'Kebijakan privasi pengelolaan data di '.config('platform.name'))
@section('heading', 'Kebijakan Privasi')
@section('subheading', 'Penjelasan mengenai data apa saja yang dikumpulkan dan bagaimana kami menjaganya.')

@section('content')
    <article class="doc-article">
        <section>
            <h2>1. Data yang Dikumpulkan</h2>
            <ul>
                <li><strong>Pendaftaran &amp; Pengelola Toko:</strong> nama toko, nama pemilik, alamat email pengelola, dan nomor WhatsApp toko.</li>
                <li><strong>Pemesanan Pelanggan:</strong> nama pemesan, nomor telepon, alamat pengiriman (bila memilih layanan antar), catatan pesanan, serta rincian item yang dibeli.</li>
                <li><strong>Data Teknis:</strong> log aktivitas dashboard, log keamanan login, dan penghitung kunjungan produk anonim berbasis sesi harian.</li>
            </ul>
        </section>
        <section>
            <h2>2. Penggunaan Data</h2>
            <p>Data pesanan digunakan semata-mata untuk memproses pesanan pada toko terkait, menyiapkan ringkasan WhatsApp, dan menampilkan status pelacakan pesanan kepada pemesan.</p>
        </section>
        <section>
            <h2>3. Isolasi &amp; Keamanan Data</h2>
            <p>Setiap toko terisolasi di database sehingga admin satu toko tidak dapat mengakses data pesanan, produk, maupun pelanggan milik toko lain. Kata sandi akun pengelola disimpan dalam bentuk hash terenkripsi.</p>
        </section>
        <section>
            <h2>4. Permintaan Penghapusan Data</h2>
            <p>Pemilik toko atau pelanggan dapat menghubungi pengelola platform atau toko terkait untuk memperbarui maupun menghapus data yang sudah tidak diperlukan.</p>
        </section>
    </article>
@endsection
