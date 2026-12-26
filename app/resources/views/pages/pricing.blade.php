@extends('pages.layout')
@section('title', 'Harga & Paket')
@section('description', 'Pilihan paket '.config('platform.name').' untuk UMKM, toko online, kafe, hingga usaha multi-cabang.')
@section('heading', 'Harga & Paket')
@section('subheading', 'Mulai gratis tanpa kartu kredit. Upgrade kapan saja saat tokomu makin ramai.')

@section('content')
    <div class="pricing-grid">
        @foreach($plans as $plan)
            <article class="plan-card @if($plan['popular']) is-popular @endif">
                <div class="plan-head">
                    <span class="plan-badge">{{ $plan['badge'] }}</span>
                    <h2>{{ $plan['name'] }}</h2>
                    <p class="plan-price"><strong>{{ $plan['price_label'] }}</strong><span>{{ $plan['period'] }}</span></p>
                    <p class="plan-desc">{{ $plan['description'] }}</p>
                </div>
                <ul class="plan-features">
                    @foreach($plan['features'] as $feature)
                        <li>{{ $feature }}</li>
                    @endforeach
                </ul>
                <a class="btn plan-cta" href="{{ route('register', ['plan' => $plan['id']]) }}">{{ $plan['cta'] }}</a>
            </article>
        @endforeach
    </div>

    <div class="faq-list" style="margin-top: 56px;">
        <article class="faq-item">
            <h2>Apakah bisa mulai gratis dulu?</h2>
            <p>Bisa. Paket Starter gratis selamanya untuk membantu usaha kuliner langsung punya halaman menu online dan menerima pesanan rapi ke WhatsApp.</p>
        </article>
        <article class="faq-item">
            <h2>Apakah harga bisa berubah atau dibatalkan kapan saja?</h2>
            <p>Ya, tidak ada kontrak jangka panjang. Anda bisa upgrade atau kembali ke paket Starter kapan saja tanpa kehilangan data menu maupun riwayat pesanan.</p>
        </article>
    </div>
@endsection
