<section class="settings-section" id="tim" aria-labelledby="team-title">
    <h3 id="team-title">Tim &amp; Akses ({{ $teamMembers->count() }} / {{ $planSummary['max_admins'] }} akun)</h3>
    <p>Undang kasir atau pemilik tambahan. Kasir dapat memproses pesanan dan mengubah status stok tersedia/habis tanpa akses pengaturan toko atau tagihan.</p>

    @if($errors->team->any())
        <div class="notice error" role="alert">{{ $errors->team->first() }}</div>
    @endif

    @if($creds = session('team_credentials'))
        <div class="credentials" style="margin-bottom:16px;">
            <h4 style="margin:0 0 6px; font-size:16px;">Simpan kata sandi sementara untuk {{ $creds['email'] }}</h4>
            <p style="margin:0 0 8px; color:var(--muted); font-size:13.5px;">Peran: <strong>{{ $creds['role'] }}</strong> · Kata sandi hanya ditampilkan sekali.</p>
            <code>{{ $creds['password'] }}</code>
        </div>
    @endif

    <div class="platform-stores" style="margin-bottom:16px;">
        @foreach($teamMembers as $member)
            <article class="application" style="padding:12px 16px;">
                <div>
                    <strong>{{ $member->email }}</strong>
                    <span class="flag" style="margin-left:8px;">{{ $member->roleLabel() }}</span>
                    <p style="margin-top:4px;">{{ $member->last_login_at ? 'Terakhir masuk '.$member->last_login_at->diffForHumans() : 'Belum pernah masuk' }}</p>
                </div>
                @if($member->id !== auth('admin')->id())
                    <form method="post" action="{{ route('admin.team.destroy', $member->id) }}" onsubmit="return confirm('Hapus akses {{ $member->email }}?')">
                        @csrf @method('DELETE')
                        <button class="button button-danger button-small" type="submit">Hapus</button>
                    </form>
                @endif
            </article>
        @endforeach
    </div>

    <form method="post" action="{{ route('admin.team.store') }}">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="team-email">Email anggota baru</label>
                <input id="team-email" name="email" type="email" required maxlength="255" placeholder="kasir@toko.com" value="{{ old('email') }}">
            </div>
            <div class="field">
                <label for="team-role">Peran</label>
                <select id="team-role" name="role">
                    <option value="cashier">Kasir (kelola pesanan &amp; stok habis)</option>
                    <option value="owner">Pemilik (akses penuh toko)</option>
                </select>
            </div>
        </div>
        <div class="form-actions">
            <button class="button button-primary" type="submit" @disabled($teamMembers->count() >= $planSummary['max_admins'])>
                {{ $teamMembers->count() >= $planSummary['max_admins'] ? 'Kuota Tim Penuh' : 'Tambah Anggota Tim' }}
            </button>
        </div>
    </form>
</section>
