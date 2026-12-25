@extends('order.layout')
@php
    use App\Support\CurrentStore;
    use App\Support\OrderStatus;

    $storeName = trim((string) ($settings['store_name'] ?? '')) ?: 'Toko';
@endphp

@section('title', $code ? 'Lacak '.$code : 'Lacak Pesanan')

@section('content')
@if (! $code)
    <section class="order-hero">
        <h1>Lacak Pesanan</h1>
        <p>Lihat sampai mana pesananmu dari tautan yang kamu terima.</p>
    </section>
    @include('order.lookup-form')
@else
    @php
        [$headline, $detail] = match ($status) {
            OrderStatus::PENDING => ['Menunggu konfirmasi toko', 'Pesananmu sudah masuk dan akan dicek oleh toko.'],
            OrderStatus::PROCESSING => ['Pesananmu diproses', 'Pesanan sedang disiapkan.'],
            OrderStatus::COMPLETED => ['Pesanan selesai', 'Terima kasih sudah memesan di '.$storeName.'.'],
            OrderStatus::CANCELLED => ['Pesanan dibatalkan', 'Hubungi toko kalau kamu butuh bantuan atau ingin memesan lagi.'],
            default => [$status_label, ''],
        };
        $flow = OrderStatus::flow();
        $currentIndex = array_search($status, $flow, true);
    @endphp
    <section class="order-hero {{ $status === OrderStatus::CANCELLED ? 'is-cancelled' : '' }}">
        <h1>{{ $headline }}</h1>
        <p>{{ $detail }}</p>
        @if ($currentIndex !== false)
            <ol class="track-timeline" aria-label="Progres pesanan">
                @foreach ($flow as $index => $step)
                    <li class="{{ $index <= $currentIndex ? 'is-done' : '' }}" @if ($index === $currentIndex) aria-current="step" @endif>{{ OrderStatus::label($step) }}</li>
                @endforeach
            </ol>
        @endif
    </section>

    <section class="receipt" aria-label="Rincian pesanan">
        <header class="receipt-head">
            <h2>#{{ $code }}</h2>
            <p>{{ OrderStatus::time($created_at) }}</p>
        </header>
        <dl class="receipt-facts">
            <div><dt>Nama</dt><dd>{{ $name }}</dd></div>
            <div>
                <dt>Layanan</dt>
                <dd>{{ $service }}@if ($service === 'Antar' && $delivery_distance_meters), ±{{ number_format($delivery_distance_meters / 1000, 1, ',', '.') }} km @endif</dd>
            </div>
        </dl>
        @include('order.receipt', ['serviceFee' => $service_fee])
    </section>
    @if ($updated_at && $updated_at !== $created_at)
        <p class="order-note">Terakhir diperbarui: {{ OrderStatus::time($updated_at) }}</p>
    @endif

    <div class="order-actions">
        @if ($whatsapp !== '')
            <a class="order-button" href="https://wa.me/{{ $whatsapp }}?text={{ rawurlencode('Halo '.$storeName.', saya ingin menanyakan pesanan #'.$code.'.') }}" target="_blank" rel="noopener noreferrer">Hubungi toko</a>
        @endif
        <a class="order-button {{ $whatsapp !== '' ? 'is-quiet' : '' }}" href="{{ CurrentStore::url() }}#productGrid">Pesan lagi</a>
    </div>
@endif
@endsection
