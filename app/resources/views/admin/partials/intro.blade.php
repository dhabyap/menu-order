        @if(session('success'))
            <div id="flash-success" data-message="{{ session('success') }}" hidden></div>
        @endif
        @if($errors->any() && !session('success'))
            <div class="notice error" id="flash-errors" role="alert">
                <strong>Periksa kembali informasi berikut:</strong>
                <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @if(auth('admin')->check() && !auth('admin')->user()->isPlatformAdmin() && !auth('admin')->user()->hasVerifiedEmail())
            <div class="notice" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-bottom:16px;" role="status">
                <span>Email pengelola (<strong>{{ auth('admin')->user()->email }}</strong>) belum diverifikasi. Periksa kotak masuk Anda untuk tautan verifikasi.</span>
                <form method="post" action="{{ route('admin.verification.send') }}" style="margin:0">
                    @csrf
                    <button class="button button-soft button-small" type="submit">Kirim ulang email verifikasi</button>
                </form>
            </div>
        @endif

