@extends('order.layout')

@section('title', 'Kode Tidak Ditemukan')

@section('content')
    <section class="order-hero">
        <h1>Kode Tidak Ditemukan</h1>
        <p>Pastikan tautan lacaknya tersalin lengkap, lalu coba lagi. Nomor pesanan saja tidak bisa dipakai untuk melacak.</p>
    </section>
    @include('order.lookup-form')
@endsection
