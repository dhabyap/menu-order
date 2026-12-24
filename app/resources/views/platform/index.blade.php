@extends('platform.layout')
@section('title', 'Semua toko')
@section('content')
    <h1>Semua toko</h1>
    <p>{{ $stores->where('active', true)->count() }} toko aktif, {{ number_format($orders->sum('recent'), 0, ',', '.') }} pesanan dalam 30 hari terakhir.</p>

    @if($applications->isNotEmpty())
        <h2 class="block-title">Pengajuan baru</h2>
        @foreach($applications as $item)
            <article class="application">
                <div>
                    <strong>{{ $item->store_name }}</strong>
                    <p>{{ $item->owner_name }} · {{ $item->whatsapp }} · {{ $item->created_at->diffForHumans() }}</p>
                    @if($item->note)<p>{{ $item->note }}</p>@endif
                </div>
                <div class="row-actions">
                    <a class="button button-soft button-small" href="https://wa.me/{{ $item->whatsapp }}" target="_blank" rel="noopener noreferrer">Chat</a>
                    <form method="post" action="{{ route('platform.applications.dismiss', $item) }}">@csrf<button class="button button-soft button-small" type="submit">Tutup</button></form>
                    <a class="button button-primary button-small" href="{{ route('platform.index', ['pengajuan' => $item->id]) }}#buat-toko">Buat toko</a>
                </div>
            </article>
        @endforeach
        <h2 class="block-title">Toko</h2>
    @endif

    <div class="platform-stores">
        @foreach($stores as $store)
            @php($summary = $orders->get($store->id))
            <article class="store-row">
                <div>
                    <h3><a href="{{ route('platform.stores.show', $store) }}">{{ $store->name }}</a></h3>
                    <a class="store-url" href="{{ $store->url() }}" target="_blank" rel="noopener">{{ preg_replace('~^https?://~', '', $store->url()) }}</a>
                    <div class="store-flags">@unless($store->active)<span class="flag off">Nonaktif</span>@endunless @if(in_array($store->id, $withoutWhatsApp))<span class="flag">WhatsApp belum diisi</span>@endif</div>
                </div>
                <dl><dt>Menu</dt><dd>{{ $products[$store->id] ?? 0 }}</dd></dl>
                <dl><dt>Pesanan 30 hari</dt><dd>{{ $summary->recent ?? 0 }}</dd></dl>
                <dl><dt>Nilai 30 hari</dt><dd>Rp{{ number_format($summary->recent_value ?? 0, 0, ',', '.') }}</dd></dl>
                <div class="row-actions">
                    <a class="button button-soft button-small" href="{{ route('platform.stores.show', $store) }}">Atur</a>
                    <form method="post" action="{{ route('platform.stores.open', $store) }}">@csrf<button class="button button-primary button-small" type="submit">Buka dashboard</button></form>
                </div>
            </article>
        @endforeach
    </div>

    <h2 class="block-title" id="buat-toko">Buat toko{{ $application ? ' untuk '.$application->store_name : '' }}</h2>
    <p>Akun admin langsung dibuat dengan kata sandi acak.</p>
    <section class="card">
        @if($errors->create->any())<div class="notice error" role="alert"><ul>@foreach($errors->create->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="post" action="{{ route('platform.stores.store') }}">
            @csrf
            <input type="hidden" name="application_id" value="{{ old('application_id', $application?->id) }}">
            <div class="form-grid">
                <div class="field"><label for="new-name">Nama toko</label><input id="new-name" name="name" required maxlength="120" value="{{ old('name', $application?->store_name) }}"></div>
                <div class="field"><label for="new-slug">Alamat toko</label><input id="new-slug" name="slug" required maxlength="60" pattern="[a-z0-9]+(-[a-z0-9]+)*" autocapitalize="none" placeholder="kopi-senja" value="{{ old('slug', $suggestedSlug) }}"><span class="field-hint">{{ preg_replace('~^https?://~', '', url('/')) }}/<b id="slug-preview">kopi-senja</b></span></div>
                <div class="field"><label for="new-email">Email admin</label><input id="new-email" name="email" type="email" required maxlength="255" value="{{ old('email') }}"></div>
                <div class="field"><label for="new-whatsapp">WhatsApp penerima pesanan</label><input id="new-whatsapp" name="whatsapp" inputmode="numeric" placeholder="6281234567890" value="{{ old('whatsapp', $application?->whatsapp) }}"><span class="field-hint">Boleh dikosongkan, tapi toko belum bisa menerima pesanan.</span></div>
            </div>
            <div class="form-actions"><button class="button button-primary" type="submit">Buat toko</button></div>
        </form>
    </section>
    <script>
        (() => {
            const name = document.getElementById('new-name'), slug = document.getElementById('new-slug'), preview = document.getElementById('slug-preview');
            let own = slug.value !== '';
            const show = () => { preview.textContent = slug.value || 'kopi-senja'; };
            name.addEventListener('input', () => {
                if (own) return;
                slug.value = name.value.toLowerCase().normalize('NFD').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60);
                show();
            });
            slug.addEventListener('input', () => { own = slug.value !== ''; show(); });
            show();
        })();
    </script>
@endsection
