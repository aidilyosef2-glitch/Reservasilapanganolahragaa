@if ($errors->any())
    <div class="notice notice-error" role="alert">
        <p>Periksa kembali informasi berikut:</p>
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
