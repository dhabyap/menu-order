@php
    $rupiah = fn ($value) => 'Rp'.number_format((int) $value, 0, ',', '.');
    $compact = fn ($value) => $value >= 1000000 ? 'Rp'.rtrim(rtrim(number_format($value / 1000000, 1, ',', '.'), '0'), ',').' jt' : ($value >= 1000 ? 'Rp'.number_format($value / 1000, 0, ',', '.').' rb' : 'Rp'.$value);
    $pending = $overview['counts']['pending'];
    $active = $pending + $overview['counts']['processing'];
    $storeUrl = \App\Support\CurrentStore::url();
    $hours = \App\Support\StoreHours::fromSettings(\App\Support\CurrentStore::settings()->all());
    $week = $overview['week'];
    $change = $week['previous'] > 0 ? (int) round(($week['value'] - $week['previous']) / $week['previous'] * 100) : null;
    $best = $overview['best'];
@endphp
<div class="ov-head">
    <div>
        <h1>{{ $pending ? $pending.' pesanan menunggu' : (array_sum($overview['counts']) ? 'Semua pesanan sudah ditangani' : 'Belum ada pesanan') }}</h1>
        <p><span class="open-dot {{ $hours->isOpen() ? 'is-open' : '' }}" aria-hidden="true"></span>{{ $hours->label() }}</p>
    </div>
    <div class="share">
        <span>{{ preg_replace('#^https?://#', '', $storeUrl) }}</span>
        <button class="button button-primary button-small" type="button" data-copy="{{ $storeUrl }}">Salin tautan</button>
        <button class="button button-soft button-small" type="button" data-qr-open>Kode QR</button>
    </div>
</div>

@if($overview['missing'])
<section class="setup" aria-label="Lengkapi toko">
    <h2>Lengkapi tokomu</h2>
    <ul>@foreach($overview['missing'] as $step)<li><button type="button" data-go-tab="{{ $step['tab'] }}">{{ $step['text'] }} <span aria-hidden="true">→</span></button></li>@endforeach</ul>
</section>
@endif

<div class="figures">
    <div class="figure"><span>Hari ini</span><strong>{{ $rupiah($overview['today']['value']) }}</strong><em>{{ $overview['today']['orders'] }} pesanan</em></div>
    <div class="figure"><span>7 hari terakhir</span><strong>{{ $rupiah($week['value']) }}</strong>
        <em>@if($change === null)Belum ada pembanding @elseif($change === 0)Sama dengan 7 hari sebelumnya @else<b class="{{ $change > 0 ? 'up' : 'down' }}">{{ $change > 0 ? '▲' : '▼' }} {{ abs($change) }}%</b> dari 7 hari sebelumnya @endif</em></div>
    <div class="figure"><span>Rata-rata per pesanan</span><strong>{{ $overview['average'] === null ? '-' : $rupiah($overview['average']) }}</strong><em>30 hari terakhir</em></div>
    <div class="figure"><span>Menu tersedia</span><strong>{{ $overview['available'] }}</strong><em>{{ $overview['soldOut'] ? $overview['soldOut'].' menu habis' : 'Tidak ada yang habis' }}</em></div>
</div>

<div class="ov-grid">
    <section class="panel queue" aria-labelledby="queue-title">
        <div class="ov-title"><h2 id="queue-title">Perlu ditangani</h2>@if($active > $overview['queue']->count())<button class="text-button" type="button" data-go-tab="pesanan">Lihat semua {{ $active }}</button>@endif</div>
        @forelse($overview['queue'] as $order)
            <article class="queue-item">
                <div class="queue-main">
                    <h3>{{ $order->customer_name }} <span class="order-status status-{{ $order->status }}">{{ \App\Support\OrderStatus::label($order->status) }}</span></h3>
                    <p>{{ \App\Support\OrderStatus::itemsSummary($order->items) }}</p>
                    @if($order->note)<p class="queue-note">Catatan: {{ $order->note }}</p>@endif
                    <small>{{ \App\Support\OrderStatus::time($order->created_at) }} · {{ $order->service }} · <span class="nowrap">{{ $order->code }}</span></small>
                </div>
                <strong class="queue-total">{{ $rupiah($order->total) }}</strong>
                @include('admin.partials.order-actions', ['order' => $order])
            </article>
        @empty
            <div class="empty-state"><strong>Tidak ada antrean</strong>Pesanan baru otomatis muncul di sini.</div>
        @endforelse
    </section>

    <div class="ov-side">
        <section class="panel" aria-labelledby="chart-title">
            <div class="ov-title"><h2 id="chart-title">Nilai pesanan 14 hari</h2></div>
            @if($overview['axis'])
            <div class="chart" data-chart>
                <div class="chart-axis" aria-hidden="true"><span>{{ $compact($overview['axis']) }}</span><span>{{ $compact($overview['axis'] / 2) }}</span><span>0</span></div>
                <div class="chart-plot">
                    @foreach($overview['days'] as $day)
                        <div class="chart-day" tabindex="0" role="img" aria-label="{{ $day['label'] }}: {{ $rupiah($day['value']) }}, {{ $day['orders'] }} pesanan" data-value="{{ $rupiah($day['value']) }}" data-detail="{{ $day['label'] }}, {{ $day['orders'] }} pesanan">
                            <i style="height:{{ round($day['value'] / $overview['axis'] * 100, 2) }}%"></i>
                        </div>
                    @endforeach
                </div>
                <div class="chart-dates" aria-hidden="true"><span>{{ $overview['days']->first()['short'] }}</span><span>{{ $overview['days'][7]['short'] }}</span><span>Hari ini</span></div>
                <div class="chart-tip" hidden><strong></strong><span></span></div>
            </div>
            <details class="chart-table"><summary>Lihat angkanya</summary>
                <table><thead><tr><th>Hari</th><th>Pesanan</th><th>Nilai</th></tr></thead><tbody>
                @foreach($overview['days']->reverse() as $day)<tr><td>{{ $day['label'] }}</td><td>{{ $day['orders'] }}</td><td>{{ $rupiah($day['value']) }}</td></tr>@endforeach
                </tbody></table>
            </details>
            @else
            <div class="empty-state">Belum ada pesanan dalam 14 hari terakhir.</div>
            @endif
        </section>

        <section class="panel" aria-labelledby="best-title">
            <div class="ov-title"><h2 id="best-title">Paling laku</h2><span>30 hari</span></div>
            @if($best->isNotEmpty())
            <ol class="best">
                @foreach($best as $item)
                    <li>@if($item['image'])<img src="{{ $item['image'] }}" alt="" width="44" height="44" loading="lazy">@else<span class="best-blank" aria-hidden="true">{{ mb_substr($item['name'], 0, 1) }}</span>@endif
                        <div><span>{{ $item['name'] }}</span><i style="width:{{ round($item['quantity'] / max(1, $best->first()['quantity']) * 100, 1) }}%"></i></div>
                        <strong>{{ $item['quantity'] }}</strong></li>
                @endforeach
            </ol>
            @else
            <div class="empty-state">Belum ada menu terjual dalam 30 hari terakhir.</div>
            @endif
        </section>
    </div>
</div>

@if($overview['activity']->isNotEmpty())
<section class="activity" aria-labelledby="activity-title">
    <h2 id="activity-title">Perubahan terakhir</h2>
    <ul>@foreach($overview['activity'] as $log)<li><span>{{ $log->description }}</span><time>{{ \App\Support\OrderStatus::time($log->created_at) }}</time></li>@endforeach</ul>
</section>
@endif
