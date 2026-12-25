<form class="order-lookup" method="GET" action="{{ \App\Support\CurrentStore::url('/track') }}">
    <label for="trackToken">Tautan atau kode lacak</label>
    <input id="trackToken" type="text" name="token" required autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="Tempel di sini">
    <button class="order-button" type="submit">Lacak pesanan</button>
    <p>Tautan lacak ada di pesan WhatsApp yang dikirim setelah checkout.</p>
</form>
