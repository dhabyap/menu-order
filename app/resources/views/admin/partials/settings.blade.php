        @if(empty($hideOwnHeading ?? false))
        <details class="settings-details" open>
            <summary>Pengaturan Toko</summary>
        @endif
            <div class="settings-content">
                <form method="post" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="_store" value="{{ \App\Support\CurrentStore::id() }}">
                    <div class="form-grid">
                        <div class="field full"><label for="store-logo">Logo toko</label><div class="image-upload"><span class="image-preview" id="store-logo-preview" aria-label="Pratinjau logo toko">@if($logoUrl)<img src="{{ $logoUrl }}" alt="Pratinjau logo toko">@else✿@endif</span><span><input id="store-logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp"><span class="field-hint">JPEG, PNG, atau WebP · maksimal 5 MB dan 4000 × 4000 piksel. Gambar dikompresi otomatis.</span><label class="check-line"><input type="checkbox" name="remove_logo" value="1"> Hapus logo saat ini</label></span></div></div>
                        <div class="field"><label for="store-name">Nama toko</label><input id="store-name" name="store_name" required maxlength="120" value="{{ old('store_name', $settings['store_name'] ?? 'Toko') }}"></div>
                        <div class="field"><label for="store-tagline">Slogan</label><input id="store-tagline" name="store_tagline" maxlength="120" value="{{ old('store_tagline', $settings['store_tagline'] ?? '') }}" placeholder="Slogan singkat toko"></div>
                        <div class="field"><label for="hero-heading">Judul halaman depan</label><input id="hero-heading" name="hero_heading" required maxlength="160" value="{{ old('hero_heading', $settings['hero_heading'] ?? 'Pilih favoritmu.') }}"></div>
                        <div class="field full">
                            <label>Preset gaya usaha (1-klik isi tema &amp; warna)</label>
                            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:6px;">
                                @foreach(\App\Support\StoreTheme::PRESETS as $presetKey => $preset)
                                    <button type="button" class="button button-soft button-small preset-apply-btn"
                                        data-theme="{{ $preset['theme'] }}"
                                        data-brand="{{ $preset['brand_color'] }}"
                                        data-accent="{{ $preset['accent_color'] }}">{{ $preset['label'] }}</button>
                                @endforeach
                            </div>
                            <span class="field-hint">Klik salah satu preset lalu tekan Simpan Pengaturan untuk menerapkan tema &amp; warna.</span>
                        </div>
                        <div class="field full"><label for="store-theme">Tema halaman toko</label><select id="store-theme" name="theme">@foreach(\App\Support\StoreTheme::THEMES as $themeKey => $themeLabel)<option value="{{ $themeKey }}" @selected(old('theme', \App\Support\StoreTheme::name($settings['theme'] ?? null)) === $themeKey)>{{ $themeLabel }}</option>@endforeach</select><span class="field-hint">Lihat contoh: @foreach(array_keys(\App\Support\StoreTheme::THEMES) as $themeKey)<a href="{{ \App\Support\CurrentStore::url('?tema='.$themeKey) }}" target="_blank" rel="noopener">{{ ucfirst($themeKey) }}</a>@if(!$loop->last) · @endif @endforeach</span></div>
                        <div class="field"><label for="brand-color">Warna utama</label><input id="brand-color" name="brand_color" type="color" value="{{ old('brand_color', $settings['brand_color'] ?? \App\Support\StoreTheme::DEFAULT_BRAND) }}" style="height:44px;padding:4px"><span class="field-hint">Tombol, footer, dan tautan di halaman menu.</span></div>
                        <div class="field"><label for="accent-color">Warna aksen</label><input id="accent-color" name="accent_color" type="color" value="{{ old('accent_color', $settings['accent_color'] ?? \App\Support\StoreTheme::DEFAULT_ACCENT) }}" style="height:44px;padding:4px"><span class="field-hint">Latar bagian atas halaman menu.</span></div>
                        <div class="field"><label for="store-open">Jam buka</label><input id="store-open" name="open_time" type="time" value="{{ old('open_time', $settings['open_time'] ?? config('store.open_time', '08:00')) }}" maxlength="5"></div>
                        <div class="field"><label for="store-close">Jam tutup</label><input id="store-close" name="close_time" type="time" value="{{ old('close_time', $settings['close_time'] ?? config('store.close_time', '21:00')) }}" maxlength="5"></div>
                        <div class="field"><label for="whatsapp">WhatsApp toko</label><input id="whatsapp" name="whatsapp" inputmode="numeric" pattern="62[1-9][0-9]{7,12}" value="{{ old('whatsapp', $settings['whatsapp'] ?? '') }}" placeholder="6281234567890"><span class="field-hint">Format internasional, angka saja.</span></div>
                        <div class="field"><label for="delivery-fee">Ongkir dasar (Rp)</label><input id="delivery-fee" name="delivery_fee" type="number" min="0" max="10000000" required value="{{ old('delivery_fee', $settings['delivery_fee'] ?? 0) }}"></div>
                        <div class="field"><label for="delivery-fee-per-km">Tarif per km (Rp)</label><input id="delivery-fee-per-km" name="delivery_fee_per_km" type="number" min="0" max="10000000" value="{{ old('delivery_fee_per_km', $settings['delivery_fee_per_km'] ?? 0) }}" placeholder="0 = ongkir tetap"><span class="field-hint">Isi 0 jika ongkir tidak tergantung jarak.</span></div>
                        <div class="field full">
                            <label>Lokasi toko (untuk hitung ongkir)</label>
                            <p class="field-hint">
                                @if(! empty($settings['store_latitude']) && ! empty($settings['store_longitude']))<a href="https://maps.google.com/?q={{ urlencode($settings['store_latitude']) }},{{ urlencode($settings['store_longitude']) }}" target="_blank" rel="noopener">Lihat di Google Maps</a>@else Klik kanan titik toko di Google Maps, lalu salin angkanya ke sini. @endif
                            </p>
                            <div class="field"><label for="store-latitude">Latitude</label><input id="store-latitude" name="store_latitude" type="number" step="any" value="{{ old('store_latitude', $settings['store_latitude'] ?? '') }}"></div>
                            <div class="field"><label for="store-longitude">Longitude</label><input id="store-longitude" name="store_longitude" type="number" step="any" value="{{ old('store_longitude', $settings['store_longitude'] ?? '') }}"></div>
                        </div>
                        <div class="field full"><label for="store-address-input">Alamat lengkap toko</label><input id="store-address-input" name="store_address" maxlength="500" value="{{ old('store_address', $settings['store_address'] ?? '') }}" placeholder="Jl. Contoh No. 1, Kel. Contoh, Kec. Contoh, Kota"></div>
                        <input type="hidden" name="delivery_included_km" value="{{ old('delivery_included_km', $settings['delivery_included_km'] ?? 0) }}">
                        <input type="hidden" name="delivery_rounding_km" value="{{ old('delivery_rounding_km', $settings['delivery_rounding_km'] ?? 0.5) }}">
                        <input type="hidden" name="delivery_max_km" value="{{ old('delivery_max_km', $settings['delivery_max_km'] ?? 0) }}">
                        <div class="field full"><label for="hero-description">Deskripsi halaman depan</label><textarea id="hero-description" name="hero_description" required maxlength="500">{{ old('hero_description', $settings['hero_description'] ?? 'Telusuri menu yang tersedia dan sesuaikan pilihan sebelum memesan.') }}</textarea></div>
                        <div class="field full"><label for="marketing-badges">Informasi singkat</label><textarea id="marketing-badges" name="marketing_badges" maxlength="1000" placeholder="Jam buka, area layanan, atau informasi toko">{{ old('marketing_badges', $settings['marketing_badges'] ?? '') }}</textarea><span class="field-hint">Satu informasi per baris.</span></div>
                        <div class="field full">
                            <label for="custom-domain">Domain sendiri (Custom Domain)</label>
                            <input id="custom-domain" name="custom_domain" type="text" maxlength="120" placeholder="order.tokokamu.com" value="{{ old('custom_domain', $store->custom_domain ?? '') }}" @disabled(! ($planSummary['custom_domain'] ?? false))>
                            <span class="field-hint">
                                @if($planSummary['custom_domain'] ?? false)
                                    Arahkan CNAME domain Anda ke server platform ini, lalu masukkan domain tanpa https://.
                                @else
                                    Tersedia di paket <strong>Bisnis</strong>.
                                @endif
                            </span>
                        </div>
                    </div>

                    <div class="form-actions"><button class="button button-primary" type="submit">Simpan Pengaturan</button></div>
                </form>
                <script>
                    document.querySelectorAll('.preset-apply-btn').forEach((btn) => {
                        btn.addEventListener('click', () => {
                            const theme = document.getElementById('store-theme');
                            const brand = document.getElementById('brand-color');
                            const accent = document.getElementById('accent-color');
                            if (theme) theme.value = btn.dataset.theme;
                            if (brand) brand.value = btn.dataset.brand;
                            if (accent) accent.value = btn.dataset.accent;
                            if (window.toast) window.toast(`Preset "${btn.textContent.trim()}" diterapkan. Klik Simpan Pengaturan.`, 'info');
                        });
                    });
                </script>
                @include('admin.partials.account')
                @include('admin.partials.team')

            </div>
            @if(empty($hideOwnHeading ?? false))
        </details>
            @endif

