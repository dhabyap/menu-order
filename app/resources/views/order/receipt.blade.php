{{-- Expects $items, $subtotal, $serviceFee and $total. --}}
@php($rupiah = fn ($value) => 'Rp '.number_format((int) $value, 0, ',', '.'))
<ul class="receipt-items">
    @forelse ($items as $item)
        <li>
            <span class="receipt-qty">{{ $item['quantity'] ?? 1 }}×</span>
            <span class="receipt-name">
                {{ $item['name'] ?? 'Menu' }}
                @if (! empty($item['options']))
                    <small>{{ collect($item['options'])->map(fn ($value, $key) => is_string($key) ? $key.': '.$value : $value)->implode(' · ') }}</small>
                @endif
                @if (! empty($item['note']))
                    <small>Catatan: {{ $item['note'] }}</small>
                @endif
            </span>
            <span class="receipt-price">{{ $rupiah($item['subtotal'] ?? ($item['unit_price'] ?? 0) * ($item['quantity'] ?? 1)) }}</span>
        </li>
    @empty
        <li>Rincian menu tidak tersedia.</li>
    @endforelse
</ul>
<dl class="receipt-totals">
    @if ($serviceFee > 0)
        <div><dt>Subtotal</dt><dd>{{ $rupiah($subtotal) }}</dd></div>
        <div><dt>Ongkir</dt><dd>{{ $rupiah($serviceFee) }}</dd></div>
    @endif
    <div class="receipt-total"><dt>Total</dt><dd>{{ $rupiah($total) }}</dd></div>
</dl>
