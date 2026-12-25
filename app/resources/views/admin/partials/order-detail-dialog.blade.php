<dialog class="order-sheet" id="order-detail-dialog" aria-labelledby="order-detail-customer">
    <header class="sheet-head">
        <div>
            <h2 id="order-detail-customer">Memuat pesanan</h2>
            <p id="order-detail-meta"></p>
        </div>
        <button class="dialog-close" id="close-order-detail" type="button" aria-label="Tutup detail pesanan">×</button>
    </header>
    <p class="notice error" id="order-detail-error" role="alert" hidden></p>
    <div class="sheet-body" id="order-detail-body" hidden>
        <p class="sheet-status"><span id="order-detail-status"></span> <span id="order-detail-updated"></span></p>
        <p class="sheet-callout is-cancelled" id="order-detail-reason-row"><strong>Alasan batal</strong><span id="order-detail-reason"></span></p>
        <p class="sheet-callout" id="order-detail-note-row"><strong>Catatan pelanggan</strong><span id="order-detail-note"></span></p>

        <section aria-labelledby="order-detail-items-title">
            <h3 id="order-detail-items-title">Yang dipesan</h3>
            <ul class="sheet-items" id="order-detail-items-body"></ul>
            <dl class="sheet-totals">
                <div data-fee-row><dt>Subtotal</dt><dd id="order-detail-subtotal"></dd></div>
                <div data-fee-row><dt>Ongkir</dt><dd id="order-detail-fee"></dd></div>
                <div class="grand"><dt>Total</dt><dd id="order-detail-total"></dd></div>
            </dl>
        </section>

        <section aria-labelledby="order-detail-service">
            <h3 id="order-detail-service"></h3>
            <div class="sheet-contact" id="order-detail-address-row">
                <span id="order-detail-address"></span>
                <span class="sheet-links"><a id="order-detail-map" target="_blank" rel="noopener noreferrer">Buka peta</a><button type="button" id="order-detail-copy-address" data-copied="Alamat disalin.">Salin</button></span>
            </div>
            <div class="sheet-contact">
                <span id="order-detail-phone"></span>
                <span class="sheet-links"><button type="button" id="order-detail-copy-phone" data-copied="Nomor disalin.">Salin</button></span>
            </div>
        </section>
    </div>
    <footer class="sheet-foot" id="order-detail-foot" hidden>
        <form class="cancel-form" id="cancel-form" hidden>
            <label for="cancel-reason">Kenapa pesanan ini dibatalkan?</label>
            <textarea id="cancel-reason" rows="2" minlength="{{ \App\Support\OrderStatus::CANCEL_REASON_MIN }}" maxlength="250" required placeholder="Contoh: bahan habis, pelanggan sudah dikabari"></textarea>
            <div><button class="button button-soft" type="button" id="cancel-back">Kembali</button><button class="button button-danger-solid" type="submit">Batalkan pesanan</button></div>
        </form>
        <div class="detail-actions" id="detail-actions"></div>
    </footer>
</dialog>
