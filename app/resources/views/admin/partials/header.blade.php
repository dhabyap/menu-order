    <header class="top">
        <a class="brand" href="/" aria-label="{{ $storeName }}, kembali ke katalog">
            @if($logoUrl)<img class="mark brand-logo" src="{{ $logoUrl }}" alt="Logo {{ $storeName }}">@else<span class="mark">{{ mb_substr($storeName, 0, 1) }}</span>@endif
            <span class="brand-text">{{ $storeName }}<small>{{ $storeTagline }}</small></span>
        </a>
        <div class="top-actions">
            @if(($accessibleStores ?? collect())->count() > 1)
                <form class="store-switcher" method="post" action="{{ route('admin.stores.activate', ['id' => $activeStore->id ?? 1]) }}" data-store-switch>
                    @csrf
                    <label class="sr-only" for="active-store-select">Toko aktif</label>
                    <select id="active-store-select" aria-label="Pilih toko aktif" data-activate-template="{{ route('admin.stores.activate', ['id' => '__ID__']) }}">
                        @foreach($accessibleStores as $store)
                            <option value="{{ $store->id }}" @selected($store->id === ($activeStore->id ?? null))>{{ $store->name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
            <a class="top-link" href="/">← <span>Lihat katalog</span></a>
            <form method="post" action="{{ route('admin.logout') }}">
                @csrf
                <button class="logout-button" type="submit">Keluar</button>
            </form>
        </div>
    </header>
