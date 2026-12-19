@php
    $methodDetails = $method?->details ?? [];
    $isCreate = $method === null;
@endphp
<form method="POST" action="{{ $isCreate ? route('tenant.payments.methods.store') : route('tenant.payments.methods.update', $method) }}" enctype="multipart/form-data" class="form-grid payment-method-form">
    @csrf
    @unless ($isCreate)
        @method('PUT')
    @endunless
    <label>Nama metode
        <input type="text" name="display_name" maxlength="100" required value="{{ old('display_name', $method?->display_name) }}">
    </label>
    <label>Jenis metode
        <select name="method_type" required>
            @foreach (['bank_transfer' => 'Transfer bank', 'qris' => 'QRIS', 'cash' => 'Tunai di lokasi'] as $value => $label)
                <option value="{{ $value }}" @selected(old('method_type', $method?->method_type ?? 'bank_transfer') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label>Instruksi pembayaran
        <textarea name="instructions" rows="3" maxlength="2000">{{ old('instructions', $method?->instructions) }}</textarea>
    </label>
    <label>Nama bank
        <input type="text" name="bank_name" maxlength="100" value="{{ old('bank_name', $methodDetails['bank_name'] ?? '') }}">
    </label>
    <label>Nomor rekening
        <input type="text" name="account_number" maxlength="40" value="{{ old('account_number', $methodDetails['account_number'] ?? '') }}">
    </label>
    <label>Nama pemilik rekening
        <input type="text" name="account_holder" maxlength="150" value="{{ old('account_holder', $methodDetails['account_holder'] ?? '') }}">
    </label>
    <label>Nama penyedia QRIS
        <input type="text" name="provider_name" maxlength="120" value="{{ old('provider_name', $methodDetails['provider_name'] ?? '') }}">
    </label>
    <label>Gambar QRIS (JPG, PNG, atau WebP; maks. 5 MB)
        <input type="file" name="qris_image" accept=".jpg,.jpeg,.png,.webp">
    </label>
    @if ($method?->qris_image_path)
        <div class="form-grid-wide">
            <img class="payment-qris-image" src="{{ route('tenant.payments.methods.qris', $method) }}" alt="QRIS {{ $method->display_name }}">
        </div>
    @endif
    <label class="payment-method-active">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $method?->is_active ?? true))>
        Aktif dan dapat dipilih pelanggan
    </label>
    <div class="form-grid-action">
        <button class="button button-primary" type="submit">{{ $isCreate ? 'Tambah metode' : 'Simpan perubahan' }}</button>
    </div>
</form>
