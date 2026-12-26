@extends('platform.layout')
@section('title', $store->name)
@section('content')
    <h1>{{ $store->name }}</h1>
    <p>{{ $productCount }} menu, {{ $orderCount }} pesanan sejak dibuat {{ $store->created_at?->locale('id')->translatedFormat('j F Y') }}. Paket: <strong>{{ $planLabel }}</strong>. @unless($store->active)<span class="flag off">Nonaktif</span>@endunless</p>
    <div class="row-actions" style="justify-content:flex-start">
        <form method="post" action="{{ route('platform.stores.open', $store) }}">@csrf<button class="button button-primary" type="submit">Buka dashboard</button></form>
        <a class="button button-soft" href="{{ $store->url() }}" target="_blank" rel="noopener">Lihat halaman toko</a>
    </div>

    <h2 class="block-title">Admin toko</h2>
    @forelse($admins as $admin)
        <article class="application">
            <div><strong>{{ $admin->email }}</strong><p>{{ $admin->last_login_at ? 'Terakhir masuk '.$admin->last_login_at->diffForHumans() : 'Belum pernah masuk' }}</p></div>
            <div class="row-actions">
                <form method="post" action="{{ route('platform.admins.password', [$store, $admin->id]) }}" onsubmit="return confirm('Ganti kata sandi akun ini? Kata sandi lama langsung tidak berlaku.')">@csrf<button class="button button-soft button-small" type="submit">Reset kata sandi</button></form>
                <form method="post" action="{{ route('platform.admins.destroy', [$store, $admin->id]) }}" onsubmit="return confirm('Hapus akun admin ini?')">@csrf @method('DELETE')<button class="button button-danger button-small" type="submit">Hapus</button></form>
            </div>
        </article>
    @empty
        <p>Belum ada admin. Tambahkan satu supaya pemilik toko bisa masuk.</p>
    @endforelse
    <form class="card" style="margin-top:12px" method="post" action="{{ route('platform.admins.store', $store) }}">
        @csrf
        <div class="field"><label for="admin-email">Tambah admin</label><input id="admin-email" name="email" type="email" required maxlength="255" placeholder="nama@toko.com" value="{{ old('email') }}"></div>
        <div class="form-actions"><button class="button button-primary" type="submit">Tambah admin</button></div>
    </form>

    <h2 class="block-title">Alamat dan status</h2>
    <form class="card" method="post" action="{{ route('platform.stores.update', $store) }}">
        @csrf @method('PUT')
        <div class="form-grid">
            <div class="field"><label for="slug">Alamat toko</label><input id="slug" name="slug" required maxlength="60" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="{{ old('slug', $store->slug) }}"><span class="field-hint">Kalau diganti, tautan dan kode QR lama tidak jalan lagi.</span></div>
            <div class="field"><label for="custom_domain">Custom domain</label><input id="custom_domain" name="custom_domain" maxlength="120" placeholder="order.tokokamu.com" value="{{ old('custom_domain', $store->custom_domain) }}"><span class="field-hint">Kosongkan bila hanya memakai alamat /{slug}.</span></div>
            <div class="field">
                <label for="plan">Paket langganan</label>
                <select id="plan" name="plan">
                    @foreach($plans as $plan)
                        <option value="{{ $plan['id'] }}" @selected(old('plan', $store->plan) === $plan['id'])>{{ $plan['name'] }} ({{ $plan['price_label'] }})</option>
                    @endforeach
                </select>
                <span class="field-hint">Paket berbayar otomatis diperpanjang 30 hari dari sekarang bila diubah dari panel platform.</span>
            </div>
            <div class="field">
                <label for="plan">Paket langganan</label>
                <select id="plan" name="plan">
                    @foreach($plans as $plan)
                        <option value="{{ $plan['id'] }}" @selected(old('plan', $store->plan) === $plan['id'])>{{ $plan['name'] }} ({{ $plan['price_label'] }})</option>
                    @endforeach
                </select>
                <span class="field-hint">Paket berbayar otomatis diperpanjang 30 hari dari sekarang bila diubah dari panel platform.</span>
            </div>
            <div class="field">
                <label for="active">Status &amp; visibilitas</label>
                <label class="checkbox-field"><input id="active" type="checkbox" name="active" value="1" @checked($store->active)> Toko aktif dan bisa dibuka pelanggan</label>
                <label class="checkbox-field" style="margin-top:8px"><input id="show_on_landing" type="checkbox" name="show_on_landing" value="1" @checked($store->show_on_landing)> Tampilkan toko di direktori halaman depan</label>
            </div>
        </div>
        <div class="form-actions"><button class="button button-primary" type="submit">Simpan</button></div>
    </form>
@endsection
