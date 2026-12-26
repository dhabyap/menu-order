<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <title>Buat Toko Gratis · {{ config('platform.name') }}</title>
    <link rel="stylesheet" href="/css/fonts.css">
    <link rel="stylesheet" href="/assets/admin/login.css?v={{ @filemtime(public_path('assets/admin/login.css')) }}">
</head>
<body>
    <header class="page-top">
        <a class="brand" href="{{ route('landing') }}"><span class="mark">{{ mb_substr(config('platform.name'), 0, 1) }}</span><span>{{ config('platform.name') }}</span></a>
        <a class="back-link" href="{{ route('admin.login') }}"><span>→</span> Sudah punya akun? Masuk</a>
    </header>

    <main class="login-area">
        <div class="login-layout register-layout">
            <section class="welcome-panel" aria-label="Buat toko online">
                <div class="welcome-copy">
                    <h1>Buka tokomu dalam 1 menit.</h1>
                    <p>Isi data toko di samping. Halaman menu online dan dashboard pengelola langsung aktif begitu selesai mendaftar.</p>
                </div>
                <div class="welcome-note"><span>✓</span> Gratis mulai, tanpa kartu kredit</div>
            </section>

            <section class="form-panel" aria-labelledby="register-title">
                <h2 id="register-title">Buat Toko Baru</h2>
                <p class="form-intro">Langsung aktif dan siap dipakai untuk menerima pesanan WhatsApp.</p>

                @if($errors->any())
                    <div class="error-message" role="alert"><span>!</span><div>{{ $errors->first() }}</div></div>
                @endif

                <form method="post" action="{{ route('register.post') }}">
                    @csrf
                    <div class="trap" aria-hidden="true"><label for="website">Jangan diisi</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>

                    <div class="field">
                        <label for="name">Nama toko</label>
                        <div class="input-wrap"><input id="name" type="text" name="name" required maxlength="120" autofocus autocomplete="organization" value="{{ old('name') }}" placeholder="Contoh: Kopi Senja"></div>
                    </div>

                    <div class="field">
                        <label for="slug">Alamat toko</label>
                        <div class="input-wrap"><input id="slug" type="text" name="slug" required maxlength="60" pattern="[a-z0-9]+(-[a-z0-9]+)*" autocapitalize="none" value="{{ old('slug') }}" placeholder="kopi-senja"></div>
                        <p class="slug-preview">{{ preg_replace('~^https?://~', '', url('/')) }}/<strong id="slug-preview-text">{{ old('slug') ?: 'kopi-senja' }}</strong></p>
                    </div>

                    <div class="field">
                        <label for="preset">Jenis usaha / tampilan awal</label>
                        <select id="preset" name="preset" class="select-input">
                            @foreach($presets as $key => $preset)
                                <option value="{{ $key }}" data-desc="{{ $preset['description'] }}" @selected(old('preset', 'umum') === $key)>{{ $preset['label'] }}</option>
                            @endforeach
                        </select>
                        <p class="slug-preview" id="preset-desc">{{ $presets[old('preset', 'umum')]['description'] ?? '' }}</p>
                    </div>

                    <div class="field">
                        <label for="whatsapp">Nomor WhatsApp penerima pesanan <span class="opt">(opsional)</span></label>
                        <div class="input-wrap"><input id="whatsapp" type="tel" name="whatsapp" maxlength="20" inputmode="tel" autocomplete="tel" value="{{ old('whatsapp') }}" placeholder="081234567890"></div>
                    </div>

                    <div class="field">
                        <label for="email">Email pengelola</label>
                        <div class="input-wrap"><input id="email" type="email" name="email" required maxlength="255" autocomplete="email" value="{{ old('email') }}" placeholder="pemilik@toko.com"></div>
                    </div>

                    <div class="field-pair">
                        <div class="field">
                            <label for="password">Kata sandi</label>
                            <div class="input-wrap"><input id="password" type="password" name="password" required minlength="8" autocomplete="new-password" placeholder="Min. 8 karakter"></div>
                        </div>
                        <div class="field">
                            <label for="password_confirmation">Ulangi kata sandi</label>
                            <div class="input-wrap"><input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" placeholder="Ketik ulang"></div>
                        </div>
                    </div>

                    <label class="checkbox-terms">
                        <input type="checkbox" name="terms" value="1" required @checked(old('terms'))>
                        <span>Saya menyetujui <a href="{{ route('pages.terms') }}" target="_blank" rel="noopener">Syarat &amp; Ketentuan</a> dan <a href="{{ route('pages.privacy') }}" target="_blank" rel="noopener">Kebijakan Privasi</a>.</span>
                    </label>

                    <button class="submit-button" type="submit">Buat Toko &amp; Masuk Dashboard <span aria-hidden="true">→</span></button>
                </form>

                <p class="secure-note">Sudah punya toko? <a class="forgot-link" href="{{ route('admin.login') }}">Masuk ke dashboard</a></p>
            </section>
        </div>
    </main>
    <footer class="page-bottom">{{ config('platform.name') }}</footer>

    <script>
        (() => {
            const nameInput = document.getElementById('name');
            const slugInput = document.getElementById('slug');
            const preview = document.getElementById('slug-preview-text');
            let customSlug = slugInput.value !== '';

            const renderPreview = () => {
                preview.textContent = slugInput.value || 'kopi-senja';
            };

            nameInput.addEventListener('input', () => {
                if (customSlug) return;
                slugInput.value = nameInput.value
                    .toLowerCase()
                    .normalize('NFD')
                    .replace(/[^a-z0-9]+/g, '-')
                    .replace(/^-+|-+$/g, '')
                    .slice(0, 60);
                renderPreview();
            });

            slugInput.addEventListener('input', () => {
                customSlug = slugInput.value !== '';
                renderPreview();
            });

            const presetSelect = document.getElementById('preset');
            const presetDesc = document.getElementById('preset-desc');
            if (presetSelect && presetDesc) {
                presetSelect.addEventListener('change', () => {
                    presetDesc.textContent = presetSelect.selectedOptions[0]?.dataset.desc || '';
                });
            }
        })();
    </script>
</body>
</html>
