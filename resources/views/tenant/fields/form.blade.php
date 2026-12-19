@extends('layouts.tenant-admin')

@php
    $isEditing = $field !== null;
    $priceRules = old('price_rules');
    if ($priceRules === null) {
        $priceRules = $isEditing
            ? $field->prices->map(fn ($price) => [
                'id' => $price->id,
                'pricing_type' => $price->pricing_type,
                'day_of_week' => $price->day_of_week,
                'start_time' => substr($price->start_time, 0, 5),
                'end_time' => substr($price->end_time, 0, 5),
                'price' => $price->price,
                'valid_from' => $price->valid_from,
                'valid_until' => $price->valid_until,
                'is_active' => $price->is_active ? '1' : '0',
            ])->all()
            : [[
                'id' => '',
                'pricing_type' => 'hourly',
                'day_of_week' => '',
                'start_time' => '00:00',
                'end_time' => '23:59',
                'price' => '',
                'valid_from' => '',
                'valid_until' => '',
                'is_active' => '1',
            ]];
    }
    $selectedFacilityIds = old('facility_ids', $field?->facilities->pluck('id')->all() ?? []);
@endphp

@section('title', $isEditing ? 'Edit Lapangan' : 'Tambah Lapangan')
@section('page-heading', $isEditing ? 'Edit Lapangan' : 'Tambah Lapangan')

@section('content')
    @include('components.form-errors')

    <form method="POST"
          action="{{ $isEditing ? route('tenant.fields.update', $field) : route('tenant.fields.store') }}"
          enctype="multipart/form-data"
          class="field-form dashboard-panel">
        @csrf
        @if ($isEditing) @method('PUT') @endif

        <div class="dashboard-panel-heading">
            <div><h2>Informasi lapangan</h2><p>Tenant dan pemilik lapangan ditentukan dari akun Admin Tenant.</p></div>
        </div>

        <div class="dashboard-form-grid">
            <label>Nama lapangan
                <input name="name" value="{{ old('name', $field?->name) }}" maxlength="150" required>
            </label>
            <label>Kategori olahraga
                <select name="sport_id" required>
                    <option value="">Pilih kategori</option>
                    @foreach ($sports as $sport)
                        <option value="{{ $sport->id }}" @selected((string) old('sport_id', $field?->sport_id) === (string) $sport->id)>
                            {{ $sport->name }}{{ $sport->tenant_id === null ? ' · Global' : '' }}{{ $sport->is_active ? '' : ' · Nonaktif (terpasang)' }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label>Jenis permukaan
                <input name="surface_type" value="{{ old('surface_type', $field?->surface_type) }}" maxlength="100" placeholder="Contoh: rumput sintetis">
            </label>
            <label>Kapasitas pemain
                <input type="number" name="capacity" value="{{ old('capacity', $field?->capacity) }}" min="1" max="10000">
            </label>
            <label>Ukuran lapangan
                <input name="dimensions" value="{{ old('dimensions', $field?->dimensions) }}" maxlength="100" placeholder="Contoh: 25 x 15 meter">
            </label>
            <label>Status
                <select name="status" required>
                    @foreach (['available' => 'Available', 'maintenance' => 'Maintenance', 'inactive' => 'Inactive'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $field?->status ?? 'available') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="form-wide">Deskripsi
                <textarea name="description" rows="4" maxlength="3000">{{ old('description', $field?->description) }}</textarea>
            </label>
        </div>

        <section class="field-form-section">
            <div class="field-form-section-heading">
                <div><h3>Fasilitas</h3><p>Pilih fasilitas milik tenant ini. Tambahkan fasilitas pada halaman pengelolaan fasilitas.</p></div>
                <a class="table-action" href="{{ route('tenant.facilities.index') }}">Kelola fasilitas</a>
            </div>
            <div class="field-checkbox-grid">
                @forelse ($facilities as $facility)
                    <label class="field-checkbox">
                        <input type="checkbox" name="facility_ids[]" value="{{ $facility->id }}" @checked(in_array($facility->id, $selectedFacilityIds))>
                        <span>{{ $facility->name }} @if (! $facility->is_active)<small>(nonaktif)</small>@endif</span>
                    </label>
                @empty
                    <p class="muted">Belum ada fasilitas. Anda dapat menambahkannya sekarang.</p>
                @endforelse
            </div>
        </section>

        <section class="field-form-section">
            <div class="field-form-section-heading">
                <div><h3>Harga sewa</h3><p>Atur harga per jam, weekday/weekend, hari, waktu tertentu, dan periode berlakunya.</p></div>
                <button class="button button-secondary" id="add-price-rule" type="button">Tambah aturan harga</button>
            </div>
            <div class="price-rule-list" id="price-rule-list" data-next-index="{{ count($priceRules) }}">
                @foreach ($priceRules as $index => $rule)
                    <div class="price-rule-row">
                        <input type="hidden" name="price_rules[{{ $index }}][id]" value="{{ $rule['id'] ?? '' }}">
                        <label>Jenis harga
                            <select name="price_rules[{{ $index }}][pricing_type]" required>
                                @foreach (['hourly' => 'Per jam', 'weekday' => 'Weekday', 'weekend' => 'Weekend', 'specific_time' => 'Waktu tertentu'] as $value => $label)
                                    <option value="{{ $value }}" @selected(($rule['pricing_type'] ?? '') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Hari (opsional)
                            <select name="price_rules[{{ $index }}][day_of_week]">
                                <option value="">Semua hari</option>
                                @foreach ([0 => 'Minggu', 1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'] as $day => $label)
                                    <option value="{{ $day }}" @selected((string) ($rule['day_of_week'] ?? '') === (string) $day)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Mulai
                            <input type="time" name="price_rules[{{ $index }}][start_time]" value="{{ $rule['start_time'] ?? '00:00' }}" required>
                        </label>
                        <label>Selesai
                            <input type="time" name="price_rules[{{ $index }}][end_time]" value="{{ $rule['end_time'] ?? '23:59' }}" required>
                        </label>
                        <label>Harga (Rp)
                            <input type="number" name="price_rules[{{ $index }}][price]" value="{{ $rule['price'] ?? '' }}" min="0.01" step="0.01" required>
                        </label>
                        <label>Berlaku dari
                            <input type="date" name="price_rules[{{ $index }}][valid_from]" value="{{ $rule['valid_from'] ?? '' }}">
                        </label>
                        <label>Berlaku sampai
                            <input type="date" name="price_rules[{{ $index }}][valid_until]" value="{{ $rule['valid_until'] ?? '' }}">
                        </label>
                        <label>Status aturan
                            <select name="price_rules[{{ $index }}][is_active]">
                                <option value="1" @selected(($rule['is_active'] ?? '1') == '1')>Aktif</option>
                                <option value="0" @selected(($rule['is_active'] ?? '1') == '0')>Nonaktif</option>
                            </select>
                        </label>
                        <button class="text-action remove-price-rule" type="button">Hapus dari formulir</button>
                    </div>
                @endforeach
            </div>
        </section>

        @if ($isEditing && $field->photos->isNotEmpty())
            <section class="field-form-section">
                <div class="field-form-section-heading"><div><h3>Foto tersimpan</h3><p>Foto tetap disimpan di storage framework.</p></div></div>
                <div class="field-photo-grid">
                    @foreach ($field->photos as $photo)
                        <figure class="field-photo-item">
                            <img src="{{ Storage::disk('public')->url($photo->path) }}" alt="{{ $photo->alt_text ?: $field->name }}" loading="lazy" referrerpolicy="no-referrer">
                            <figcaption>{{ $photo->alt_text ?: $field->name }}</figcaption>
                            <button class="text-action" type="submit" form="delete-photo-{{ $photo->id }}" onclick="return confirm('Hapus foto ini?')">Hapus foto</button>
                        </figure>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="field-form-section">
            <div class="field-form-section-heading"><div><h3>Foto lapangan</h3><p>JPG, JPEG, PNG, atau WebP. Maksimal 5 foto baru per penyimpanan, masing-masing 5 MB.</p></div></div>
            <label class="field-upload-label">Pilih foto
                <input id="field-photo-input" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple>
            </label>
            <div class="field-photo-preview" id="field-photo-preview" aria-live="polite"></div>
        </section>

        <div class="dashboard-form-action field-form-actions">
            <a class="button button-secondary" href="{{ $isEditing ? route('tenant.fields.show', $field) : route('tenant.fields.index') }}">Batal</a>
            <button class="button button-primary" type="submit">{{ $isEditing ? 'Simpan perubahan' : 'Tambah lapangan' }}</button>
        </div>
    </form>

    @if ($isEditing)
        @foreach ($field->photos as $photo)
            <form id="delete-photo-{{ $photo->id }}" method="POST" action="{{ route('tenant.fields.photos.destroy', [$field, $photo]) }}">
                @csrf
                @method('DELETE')
            </form>
        @endforeach
    @endif

    <template id="price-rule-template">
        <div class="price-rule-row">
            <input type="hidden" name="price_rules[__INDEX__][id]" value="">
            <label>Jenis harga
                <select name="price_rules[__INDEX__][pricing_type]" required>
                    <option value="hourly">Per jam</option><option value="weekday">Weekday</option><option value="weekend">Weekend</option><option value="specific_time">Waktu tertentu</option>
                </select>
            </label>
            <label>Hari (opsional)
                <select name="price_rules[__INDEX__][day_of_week]">
                    <option value="">Semua hari</option><option value="0">Minggu</option><option value="1">Senin</option><option value="2">Selasa</option><option value="3">Rabu</option><option value="4">Kamis</option><option value="5">Jumat</option><option value="6">Sabtu</option>
                </select>
            </label>
            <label>Mulai <input type="time" name="price_rules[__INDEX__][start_time]" value="00:00" required></label>
            <label>Selesai <input type="time" name="price_rules[__INDEX__][end_time]" value="23:59" required></label>
            <label>Harga (Rp) <input type="number" name="price_rules[__INDEX__][price]" min="0.01" step="0.01" required></label>
            <label>Berlaku dari <input type="date" name="price_rules[__INDEX__][valid_from]"></label>
            <label>Berlaku sampai <input type="date" name="price_rules[__INDEX__][valid_until]"></label>
            <label>Status aturan <select name="price_rules[__INDEX__][is_active]"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></label>
            <button class="text-action remove-price-rule" type="button">Hapus dari formulir</button>
        </div>
    </template>
@endsection
