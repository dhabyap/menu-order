@extends('platform.layout')
@section('title', 'Sistem & akun')
@section('content')
    <h1>Sistem &amp; akun</h1>
    <h2 class="block-title">Backup database</h2>
    <p>Isinya data semua toko. Dibuat otomatis tiap hari kalau penjadwal di server aktif, dan disimpan 7 hari.</p>
    <section class="panel" style="margin-top:0">
        <div class="table-scroll">
            <table>
                <thead><tr><th>File</th><th>Ukuran</th><th>Dibuat</th><th></th></tr></thead>
                <tbody>
                @forelse($backups as $backup)
                    <tr><td>{{ $backup['name'] }}</td><td>{{ number_format($backup['size'] / 1024, 0, ',', '.') }} KB</td><td>{{ \Illuminate\Support\Carbon::createFromTimestamp($backup['modified'], config('store.timezone'))->format('d/m/Y H:i') }}</td><td><a href="{{ route('platform.backups.download', $backup['name']) }}">Unduh</a></td></tr>
                @empty
                    <tr><td colspan="4">Belum ada backup.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <form method="post" action="{{ route('platform.backups.store') }}" class="form-actions" style="justify-content:flex-start">@csrf<button class="button button-primary" type="submit">Backup sekarang</button></form>

    @include('admin.partials.account')

    <h2 class="block-title">Peringatan dan error terbaru</h2>
    <section class="panel" style="margin-top:0">
        <div class="table-scroll">
            <table>
                <thead><tr><th>Waktu</th><th>Toko</th><th>Tingkat</th><th>Kejadian</th></tr></thead>
                <tbody>
                @forelse($events as $event)
                    <tr><td>{{ $event->created_at?->timezone(config('store.timezone'))->format('d/m H:i') }}</td><td>{{ $storeNames[$event->store_id] ?? 'Platform' }}</td><td><span class="flag @if($event->level !== 'warning') off @endif">{{ $event->level }}</span></td><td>{{ \Illuminate\Support\Str::limit($event->message, 140) }}</td></tr>
                @empty
                    <tr><td colspan="4">Tidak ada peringatan.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
