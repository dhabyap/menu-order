@php
    $storeName = $storeName ?? (config('store.whatsapp_name') ?: 'Racik Tea');
    $storeInitial = mb_substr($storeName, 0, 1);
    $whatsappNumber = $whatsappNumber ?? '';
    $copyText = $message ?? (function () use ($order, $items, $storeName) {
        $lines = [
            "PESANAN BARU - {$storeName}",
            "Kode: #{$order->code}",
            'Waktu: ' . now()->format('d/m/Y H:i'),
            '-------------------------------------',
            'Data Pemesan:',
            "Nama: {$order->customer_name}",
            "No. HP: {$order->phone}",
            'Layanan: ' . ucfirst((string) $order->service),
        ];
        if ($order->service === 'Antar' && !empty($order->address)) {
            $lines[] = "Alamat: {$order->address}";
        }
        if (!empty($order->note)) {
            $lines[] = "Catatan: {$order->note}";
        }
        $lines[] = '-------------------------------------';
        $lines[] = 'Menu:';
        foreach ($items as $item) {
            $qty = $item['quantity'] ?? 1;
            $opts = !empty($item['options']) ? ' (' . collect($item['options'])->implode(', ') . ')' : '';
            $note = !empty($item['note']) ? " - {$item['note']}" : '';
            $lineTotal = $item['subtotal'] ?? ($item['unit_price'] ?? 0) * $qty;
            $lines[] = "• {$item['name']} x{$qty}{$opts}{$note} - Rp" . number_format($lineTotal, 0, ',', '.');
        }
        $lines[] = '-------------------------------------';
        $lines[] = 'Subtotal: Rp' . number_format($order->subtotal, 0, ',', '.');
        if ($order->service === 'Antar' && $order->service_fee > 0) {
            $lines[] = 'Ongkos Antar: Rp' . number_format($order->service_fee, 0, ',', '.');
        }
        $lines[] = 'Total: Rp' . number_format($order->total, 0, ',', '.');
        if ($order->service === 'Antar') {
            $lines[] = 'Ongkos antar final dikonfirmasi via WhatsApp setelah pesanan masuk.';
        }
        $lines[] = "Pesanan tersimpan dengan kode {$order->code}. Terima kasih.";
        return implode("\n", $lines);
    })();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Pesanan Tercatat · {{ $storeName }}</title>
    <link rel="stylesheet" href="/css/fonts.css">
    <link rel="stylesheet" href="/assets/catalog/catalog.css?v={{ @filemtime(public_path('assets/catalog/catalog.css')) }}">
    <style>:root{!! '{'.\App\Support\StoreTheme::cssVariables().'}' !!}</style>
</head>
<body>
<div class="shell">
    <header class="top" id="top">
        <div class="brand">
            <span class="mark" id="brandMark">{{ $storeInitial }}</span>
            <div class="brand-text">
                <span id="brandTitle">{{ $storeName }}</span>
            </div>
        </div>
        <nav class="site-nav" aria-label="Navigasi utama">
            <a href="{{ \App\Support\CurrentStore::url() }}">Menu</a>
            <a href="{{ \App\Support\CurrentStore::url() }}/track">Cek Pesanan</a>
        </nav>
    </header>

    <main class="success-page">
    <div class="success-header">
        <div class="success-icon" aria-hidden="true">✓</div>
        <h1>Pesanan Tercatat</h1>
        <p class="success-code">Kode: <strong>#{{ $order->code }}</strong></p>
        <p class="success-status">
            <span class="order-status status-{{ $order->status }}">{{ $order->status_label ?? ucfirst($order->status) }}</span>
        </p>
    </div>

    <div class="order-summary">
        <h2>Rincian Pesanan</h2>

        <div class="summary-section">
            <h3>Data Pemesan</h3>
            <dl class="summary-dl">
                <dt>Nama</dt>
                <dd>{{ $order->customer_name }}</dd>

                <dt>No. HP</dt>
                <dd>{{ $order->phone }}</dd>

                <dt>Layanan</dt>
                <dd>{{ ucfirst($order->service) }}</dd>

                @if($order->service === 'Antar' && $order->address)
                <dt>Alamat Antar</dt>
                <dd>{{ $order->address }}</dd>
                @endif

                @if($order->note)
                <dt>Catatan</dt>
                <dd>{{ $order->note }}</dd>
                @endif
            </dl>
        </div>

        <div class="summary-section">
            <h3>Menu</h3>
            <table class="summary-table">
                <thead>
                    <tr>
                        <th scope="col">Menu</th>
                        <th scope="col" class="text-right">Jumlah</th>
                        <th scope="col" class="text-right">Harga</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($items as $item)
                    <tr>
                        <td>
                            {{ $item['name'] }}
                            @if(!empty($item['options']))
                                <br><small class="text-muted">{{ collect($item['options'])->implode(', ') }}</small>
                            @endif
                            @if(!empty($item['note']))
                                <br><small class="text-muted">Catatan: {{ $item['note'] }}</small>
                            @endif
                        </td>
                        <td class="text-right">x{{ $item['quantity'] ?? 1 }}</td>
                        <td class="text-right">Rp{{ number_format($item['subtotal'] ?? ($item['unit_price'] ?? 0) * ($item['quantity'] ?? 1), 0, ',', '.') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="summary-totals">
            <div class="total-row">
                <span>Subtotal</span>
                <span>Rp{{ number_format($order->subtotal, 0, ',', '.') }}</span>
            </div>
            @if($order->service === 'Antar' && $order->service_fee > 0)
            <div class="total-row">
                <span>Ongkos Antar</span>
                <span>Rp{{ number_format($order->service_fee, 0, ',', '.') }}</span>
            </div>
            @endif
            <div class="total-row total-final">
                <span>Total</span>
                <span>Rp{{ number_format($order->total, 0, ',', '.') }}</span>
            </div>
        </div>
    </div>

    <div class="success-actions">
        @if(!empty($waUrl))
        <a href="{{ $waUrl }}" class="button button-primary button-lg" target="_blank" rel="noopener">
            <span aria-hidden="true">💬</span> Kirim ke WhatsApp
        </a>
        @else
        <p class="success-fallback">Nomor WhatsApp toko belum diatur. Simpan kode pesanan ini dan hubungi toko secara langsung.</p>
        @endif
        <button class="button button-secondary button-lg" type="button" onclick="copyOrderDetails()">
            <span aria-hidden="true">📋</span> Salin Rincian
        </button>
        @if(!empty($trackingUrl))
        <a href="{{ $trackingUrl }}" class="button button-secondary button-lg">
            <span aria-hidden="true">🧾</span> Lihat Status Pesanan
        </a>
        @endif
    </div>

    @if($whatsappNumber !== '')
    <p class="success-fallback">
        WhatsApp tidak terbuka? Hubungi <a href="https://wa.me/{{ $whatsappNumber }}">{{ $whatsappNumber }}</a>
    </p>
    @endif
    </main>
</div>

<script>
const ORDER_COPY_TEXT = @json($copyText);

function copyOrderDetails() {
    navigator.clipboard.writeText(ORDER_COPY_TEXT).then(function() {
        const btn = document.querySelector('button[onclick="copyOrderDetails()"]');
        const original = btn.innerHTML;
        btn.innerHTML = '<span aria-hidden="true">✓</span> Tersalin';
        setTimeout(() => btn.innerHTML = original, 2000);
    }).catch(function() {
        alert('Gagal menyalin. Silakan salin manual.');
    });
}
</script>
</body>
</html>