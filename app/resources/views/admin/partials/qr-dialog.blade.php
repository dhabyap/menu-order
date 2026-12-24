<dialog class="add-menu-dialog qr-dialog" id="qr-dialog" aria-labelledby="qr-title" data-url="{{ \App\Support\CurrentStore::url() }}" data-name="{{ $storeName }}" data-script="{{ asset('assets/admin/vendor/qrcode.js') }}">
    <div class="dialog-layout">
        <div class="dialog-header">
            <div>
                <h2 id="qr-title">Kode QR toko</h2>
                <p>Cetak dan tempel di meja atau kasir. Pelanggan memindainya untuk membuka menu.</p>
            </div>
            <button class="dialog-close" type="button" data-qr-close aria-label="Tutup kode QR">×</button>
        </div>
        <div class="dialog-body">
            <canvas id="qr-canvas" width="1200" height="1600" role="img" aria-label="Kode QR untuk {{ \App\Support\CurrentStore::url() }}"></canvas>
            <div class="qr-actions">
                <button class="button button-primary" type="button" id="qr-download">Unduh gambar</button>
                <button class="button button-soft" type="button" id="qr-print">Cetak</button>
            </div>
        </div>
    </div>
</dialog>
