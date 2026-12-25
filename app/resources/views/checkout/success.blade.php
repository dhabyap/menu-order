@extends('order.layout')
@php
    use App\Support\OrderStatus;

    $isPending = $order->status === OrderStatus::PENDING;
@endphp

@section('title', 'Pesanan Tercatat')

@section('content')
    <section class="order-hero {{ $order->status === OrderStatus::CANCELLED ? 'is-cancelled' : '' }}">
        <h1>{{ $isPending ? 'Pesanan tercatat' : 'Pesanan '.mb_strtolower($order->status_label) }}</h1>
        @if ($isPending && $waUrl)
            <p>Satu langkah lagi: kirim rinciannya ke WhatsApp toko supaya cepat dikonfirmasi.</p>
        @elseif (! $waUrl)
            <p>Nomor WhatsApp toko belum diatur. Simpan kode pesanan ini dan hubungi toko secara langsung.</p>
        @endif
    </section>

    <section class="receipt" aria-label="Rincian pesanan">
        <header class="receipt-head">
            <h2>#{{ $order->code }}</h2>
            <p>{{ OrderStatus::time($order->created_at) }}</p>
        </header>
        <dl class="receipt-facts">
            <div><dt>Nama</dt><dd>{{ $order->customer_name }}</dd></div>
            <div><dt>No. HP</dt><dd>{{ $order->phone }}</dd></div>
            <div><dt>Layanan</dt><dd>{{ $order->service }}</dd></div>
            @if ($order->service === 'Antar' && $order->address)
                <div><dt>Alamat</dt><dd>{{ $order->address }}</dd></div>
            @endif
            @if ($order->note)
                <div><dt>Catatan</dt><dd>{{ $order->note }}</dd></div>
            @endif
        </dl>
        @include('order.receipt', ['subtotal' => $order->subtotal, 'serviceFee' => $order->service_fee, 'total' => $order->total])
    </section>
    <p class="order-note">
        WhatsApp tidak terbuka?
        <button type="button" id="copyOrder">Salin rincian pesanan</button>
        <span id="copyResult" role="status"></span>
    </p>

    <div class="order-actions">
        @if ($waUrl)
            <a class="order-button" href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer">Kirim ke WhatsApp</a>
        @endif
        <a class="order-button {{ $waUrl ? 'is-quiet' : '' }}" href="{{ $trackingUrl }}">Lihat status</a>
    </div>
@endsection

@section('scripts')
<script>
    document.getElementById('copyOrder').addEventListener('click', async () => {
        const result = document.getElementById('copyResult');
        try {
            await navigator.clipboard.writeText(@json($message));
            result.textContent = 'Tersalin.';
        } catch {
            result.textContent = 'Gagal menyalin. Ambil tangkapan layar halaman ini.';
        }
    });
</script>
@endsection
