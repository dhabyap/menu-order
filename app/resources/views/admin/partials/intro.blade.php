        @if(session('success'))
            <div id="flash-success" data-message="{{ session('success') }}" hidden></div>
        @endif
        @if($errors->any() && !session('success'))
            <div class="notice error" id="flash-errors" role="alert">
                <strong>Periksa kembali informasi berikut:</strong>
                <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

