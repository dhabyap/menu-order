    <header class="top">
        <a class="brand" href="{{ \App\Support\CurrentStore::url() }}" aria-label="{{ $storeName }}, kembali ke katalog">
            @if($logoUrl)<img class="mark brand-logo" src="{{ $logoUrl }}" alt="Logo {{ $storeName }}">@else<span class="mark">{{ mb_substr($storeName, 0, 1) }}</span>@endif
            <span class="brand-text">{{ $storeName }}<small>{{ $storeTagline }}</small></span>
        </a>
        <div class="top-actions">
            <button class="top-link sound-toggle" type="button" id="sound-toggle" aria-pressed="true"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/><path class="sound-off" d="M4 4l16 16"/></svg><span id="sound-label">Bunyi nyala</span></button>
            <a class="top-link" href="{{ \App\Support\CurrentStore::url() }}">← <span class="wide">Lihat katalog</span><span class="narrow">Katalog</span></a>
            <form method="post" action="{{ route('admin.logout') }}">
                @csrf
                <button class="logout-button" type="submit">Keluar</button>
            </form>
        </div>
    </header>
