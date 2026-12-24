@forelse($orders as $order)
    <tr data-status="{{ $order->status }}">
        <td class="cell-order"><strong>{{ $order->customer_name }}</strong><small>{{ $order->phone }}</small><small><span class="nowrap">{{ $order->code }}</span> · <span class="nowrap">{{ \App\Support\OrderStatus::time($order->created_at) }}</span></small></td>
        <td class="cell-items">{{ \App\Support\OrderStatus::itemsSummary($order->items) }}@if($order->note)<small>Catatan: {{ $order->note }}</small>@endif</td>
        <td class="cell-service">{{ $order->service }}@if($order->address)<small>{{ $order->address }}</small>@endif</td>
        <td class="order-total">Rp{{ number_format($order->total, 0, ',', '.') }}</td>
        <td class="cell-status"><span class="order-status status-{{ $order->status }}">{{ \App\Support\OrderStatus::label($order->status) }}</span></td>
        <td class="cell-actions">@include('admin.partials.order-actions', ['order' => $order])</td>
    </tr>
@empty
    <tr><td colspan="6"><div class="empty-state"><strong>Tidak ada pesanan di sini</strong>Coba ganti status, tanggal, atau kata pencarian.</div></td></tr>
@endforelse

@if($orders->hasPages())
<tr class="pagination-row">
    <td colspan="6">
        <div class="pagination" role="navigation" aria-label="Halaman pesanan">
            {{-- Previous --}}
            @if($orders->onFirstPage())
                <button class="button button-soft button-small" disabled aria-label="Halaman sebelumnya">« Sebelumnya</button>
            @else
                <a href="{{ $orders->previousPageUrl() }}" class="button button-soft button-small" aria-label="Halaman sebelumnya">« Sebelumnya</a>
            @endif

            {{-- Page numbers --}}
            @foreach($orders->getUrlRange(1, $orders->lastPage()) as $page => $url)
                @if($page === '...')
                    <span class="pagination-ellipsis" aria-hidden="true">…</span>
                @elseif($orders->currentPage() == $page)
                    <span class="button button-small pagination-current" aria-current="page">{{ $page }}</span>
                @else
                    <a href="{{ $url }}" class="button button-soft button-small">{{ $page }}</a>
                @endif
            @endforeach

            {{-- Next --}}
            @if($orders->hasMorePages())
                <a href="{{ $orders->nextPageUrl() }}" class="button button-soft button-small" aria-label="Halaman selanjutnya">Selanjutnya »</a>
            @else
                <button class="button button-soft button-small" disabled aria-label="Halaman selanjutnya">Selanjutnya »</button>
            @endif
        </div>
    </td>
</tr>
@endif
