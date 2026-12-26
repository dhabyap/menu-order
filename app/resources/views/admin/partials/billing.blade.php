<div class="billing-summary">
    <div class="billing-stat">
        <span>Paket aktif</span>
        <strong>{{ $planSummary['label'] }}</strong>
        @if($planSummary['in_trial'])
            <small>Masa coba Pro tersisa {{ $planSummary['trial_days_left'] }} hari. Setelahnya otomatis ke Starter bila belum upgrade.</small>
        @elseif($store->subscription_ends_at)
            <small>Aktif hingga {{ $store->subscription_ends_at->locale('id')->translatedFormat('j F Y') }}</small>
        @else
            <small>Gratis selamanya hingga 20 menu.</small>
        @endif
    </div>
    <div class="billing-stat">
        <span>Kuota menu</span>
        <strong>{{ $planSummary['product_count'] }} / {{ $planSummary['product_limit'] ?? 'Tanpa batas' }}</strong>
        <small>Export CSV: {{ $planSummary['csv_export'] ? 'Tersedia' : 'Khusus Pro & Bisnis' }}</small>
    </div>
</div>

@php($pendingInvoice = $invoices->firstWhere('status', 'pending'))
@if($pendingInvoice)
    <div class="notice" style="margin: 18px 0; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px;">
        <div>
            <strong>Menunggu Pembayaran · {{ $pendingInvoice->invoice_number }}</strong>
            <div style="font-size:14px; margin-top:2px;">
                Paket {{ ucfirst($pendingInvoice->plan) }} · <strong>Rp{{ number_format($pendingInvoice->amount, 0, ',', '.') }}</strong> · Metode: {{ strtoupper(str_replace('_', ' ', $pendingInvoice->payment_method ?? 'qris')) }}
            </div>
        </div>
        <div style="display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
            @if($pendingInvoice->checkout_url)
                <a class="button button-primary button-small" href="{{ $pendingInvoice->checkout_url }}" target="_blank" rel="noopener noreferrer">Bayar Sekarang &rarr;</a>
            @endif
            @if(app()->environment('local', 'testing'))
                <form method="post" action="{{ route('admin.billing.confirm-demo', $pendingInvoice) }}" style="margin:0;">
                    @csrf
                    <button class="button {{ $pendingInvoice->checkout_url ? 'button-secondary' : 'button-primary' }} button-small" type="submit">Simulasikan Bayar Lunas</button>
                </form>
            @endif
        </div>
    </div>
@endif

<h3 style="margin: 24px 0 12px; font-size: 18px; font-weight: 800;">Upgrade atau Perpanjang Paket</h3>
<div class="billing-grid">
    @foreach($plans as $plan)
        @if($plan['price'] > 0)
            @php($isCurrentPaid = ($store->plan === $plan['id'] && ! $planSummary['in_trial'] && (! $store->subscription_ends_at || $store->subscription_ends_at->isFuture())))
            <article class="billing-card @if($isCurrentPaid) is-current @endif">
                <div>
                    <span class="flag">{{ $plan['badge'] }}</span>
                    <h4>{{ $plan['name'] }}</h4>
                    <p class="billing-price"><strong>{{ $plan['price_label'] }}</strong> <span>{{ $plan['period'] }}</span></p>
                    <p class="billing-desc">{{ $plan['description'] }}</p>
                    <ul>
                        @foreach($plan['features'] as $feature)
                            <li>{{ $feature }}</li>
                        @endforeach
                    </ul>
                </div>
                <form method="post" action="{{ route('admin.billing.checkout') }}" class="billing-form">
                    @csrf
                    <input type="hidden" name="plan" value="{{ $plan['id'] }}">
                    <select name="payment_method" aria-label="Metode pembayaran {{ $plan['name'] }}">
                        <option value="qris">QRIS (Semua e-wallet &amp; m-banking)</option>
                        <option value="va_bca">Virtual Account BCA</option>
                        <option value="va_mandiri">Virtual Account Mandiri</option>
                    </select>
                    <button class="button button-primary" type="submit">
                        {{ $isCurrentPaid ? 'Perpanjang 30 Hari' : 'Pilih & Buat Tagihan' }}
                    </button>
                </form>
            </article>
        @endif
    @endforeach
</div>

<h3 style="margin: 28px 0 12px; font-size: 18px; font-weight: 800;">Riwayat Tagihan</h3>
<div class="table-scroll">
    <table class="invoices-table">
        <thead>
            <tr>
                <th>No. Invoice</th>
                <th>Paket</th>
                <th>Nominal</th>
                <th>Metode</th>
                <th>Status</th>
                <th>Tanggal</th>
            </tr>
        </thead>
        <tbody>
            @forelse($invoices as $invoice)
                <tr>
                    <td data-label="No. Invoice"><code>{{ $invoice->invoice_number }}</code></td>
                    <td data-label="Paket">{{ ucfirst($invoice->plan) }}</td>
                    <td data-label="Nominal"><strong>Rp{{ number_format($invoice->amount, 0, ',', '.') }}</strong></td>
                    <td data-label="Metode">{{ strtoupper(str_replace('_', ' ', $invoice->payment_method ?? '-')) }}</td>
                    <td data-label="Status">
                        <span class="flag @if($invoice->status === 'failed' || $invoice->status === 'expired') off @endif">
                            {{ ucfirst($invoice->status) }}
                        </span>
                    </td>
                    <td data-label="Tanggal">{{ $invoice->created_at?->locale('id')->translatedFormat('j M Y, H:i') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" style="text-align:center; color: var(--muted);">Belum ada tagihan.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
