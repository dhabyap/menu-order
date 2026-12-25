{{-- Shortcut for a signed-in manager. Customers and managers of other stores never see it. --}}
@php
    $viewer = auth('admin')->user();
    $shop = \App\Support\CurrentStore::get();
    $dashboard = match (true) {
        (bool) $viewer?->isPlatformAdmin() => route('platform.stores.show', $shop),
        $viewer !== null && (int) $viewer->store_id === (int) $shop->id => url('/admin'),
        default => null,
    };
@endphp
@if ($dashboard)
    <div class="admin-bar">
        <span>Kamu masuk sebagai pengelola</span>
        <a href="{{ $dashboard }}">{{ $viewer->isPlatformAdmin() ? 'Kelola toko' : 'Buka dashboard' }}</a>
    </div>
@endif
