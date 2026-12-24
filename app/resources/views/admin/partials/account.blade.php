<section class="settings-section" id="akun" aria-labelledby="account-title">
    <h3 id="account-title">Akun dan kata sandi</h3>
    <p>@if(auth('admin')->user()->isPlatformAdmin())Ini akun platformmu sendiri. Kata sandi admin toko direset dari halaman toko di panel platform.@else Email dan kata sandi untuk masuk ke dashboard.@endif</p>
    @if($errors->account->any())
        <div class="notice error" id="flash-errors" role="alert">{{ $errors->account->first() }}</div>
    @endif
    <form method="post" action="{{ route('admin.account.update') }}">
        @csrf @method('PUT')
        <div class="form-grid">
            <div class="field"><label for="account-email">Email</label><input id="account-email" name="email" type="email" required maxlength="255" autocomplete="username" value="{{ $errors->account->any() ? old('email') : auth('admin')->user()->email }}"></div>
            <div class="field"><label for="account-current">Kata sandi saat ini</label><input id="account-current" name="current_password" type="password" required autocomplete="current-password"></div>
            <div class="field"><label for="account-new">Kata sandi baru</label><input id="account-new" name="password" type="password" minlength="8" autocomplete="new-password"><span class="field-hint">Minimal 8 karakter. Kosongkan kalau tidak diganti.</span></div>
            <div class="field"><label for="account-confirm">Ulangi kata sandi baru</label><input id="account-confirm" name="password_confirmation" type="password" minlength="8" autocomplete="new-password"></div>
        </div>
        @if(config('admin.password') && strcasecmp((string) config('admin.email'), auth('admin')->user()->email) === 0)
            <p class="field-hint">Kata sandi di berkas .env server (ADMIN_PASSWORD) tetap bisa dipakai untuk akun ini.</p>
        @endif
        <label class="check-line"><input type="checkbox" data-show-passwords> Tampilkan kata sandi</label>
        <div class="form-actions"><button class="button button-primary" type="submit">Simpan akun</button></div>
    </form>
</section>
<script>
    document.querySelector('[data-show-passwords]').addEventListener('change', (event) => {
        document.querySelectorAll('#akun input[name$="password"], #akun input[name="password_confirmation"]').forEach((input) => { input.type = event.target.checked ? 'text' : 'password'; });
    });
</script>
