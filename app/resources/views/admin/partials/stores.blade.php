            <div class="settings-content">
                <div class="table-scroll">
                    <table class="orders-table" id="stores-table">
                        <thead>
                            <tr>
                                <th>Toko</th>
                                <th>Slug</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse(($accessibleStores ?? collect()) as $store)
                                <tr>
                                    <td>
                                        {{ $store->name }}
                                        @if($store->id === ($activeStore->id ?? null))
                                            <span class="badge badge-active">Aktif</span>
                                        @endif
                                    </td>
                                    <td><code>{{ $store->slug }}</code></td>
                                    <td>
                                        <span class="badge {{ $store->is_active ? 'badge-active' : 'badge-inactive' }}">
                                            {{ $store->is_active ? 'Buka' : 'Tutup' }}
                                        </span>
                                    </td>
                                    <td>
                                        @if($store->id === ($activeStore->id ?? null))
                                            <span class="field-hint">Sedang dipakai</span>
                                        @else
                                            <form method="post" action="{{ route('admin.stores.activate', ['id' => $store->id]) }}">
                                                @csrf
                                                <button class="button button-soft button-small" type="submit">Jadikan aktif</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" style="text-align:center; color: var(--muted);">Belum ada toko.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="panel-heading" style="margin-top: 24px;">
                    <div>
                        <h2>Toko Baru</h2>
                        <p>Slug dipakai pada alamat katalog publik <code>/s/{slug}</code>.</p>
                    </div>
                </div>
                <form method="post" action="{{ route('admin.stores.store') }}">
                    @csrf
                    <div class="form-grid">
                        <div class="field">
                            <label for="new-store-name">Nama toko</label>
                            <input id="new-store-name" name="name" required maxlength="120" value="{{ old('name') }}" placeholder="Cabang Kedua">
                        </div>
                        <div class="field">
                            <label for="new-store-slug">Slug (opsional)</label>
                            <input id="new-store-slug" name="slug" maxlength="60" value="{{ old('slug') }}" placeholder="cabang-kedua">
                            <span class="field-hint">Huruf kecil, angka, tanda hubung. Kosongkan untuk dibuat otomatis.</span>
                        </div>
                        <div class="field">
                            <label for="new-store-domain">Domain kustom (opsional)</label>
                            <input id="new-store-domain" name="domain" maxlength="190" value="{{ old('domain') }}" placeholder="kedai.contoh.com">
                            <span class="field-hint">Tanpa http:// atau path. Butuh DNS mengarah ke server ini.</span>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">Buat Toko</button>
                    </div>
                </form>

                <div class="panel-heading" style="margin-top: 24px;">
                    <div>
                        <h2>Akun Pengelola</h2>
                        <p>Buat akun baru yang langsung terhubung ke toko aktif.</p>
                    </div>
                </div>
                <form method="post" action="{{ route('admin.admins.store') }}">
                    @csrf
                    <div class="form-grid">
                        <div class="field">
                            <label for="new-admin-email">Email</label>
                            <input id="new-admin-email" name="email" type="email" required maxlength="190" value="{{ old('email') }}" placeholder="pengelola@contoh.com">
                        </div>
                        <div class="field">
                            <label for="new-admin-password">Kata sandi</label>
                            <input id="new-admin-password" name="password" type="password" required minlength="8" autocomplete="new-password">
                            <span class="field-hint">Minimal 8 karakter.</span>
                        </div>
                        <div class="field">
                            <label for="new-admin-password-confirmation">Ulangi kata sandi</label>
                            <input id="new-admin-password-confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password">
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">Buat Akun</button>
                    </div>
                </form>
            </div>
