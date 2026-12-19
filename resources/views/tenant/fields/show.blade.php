@extends('layouts.tenant-admin')

@section('title', 'Detail Lapangan')
@section('page-heading', 'Detail Lapangan')

@section('content')
    @include('components.form-errors')

    @php
        $statusClass = match ($field->status) {
            'available', 'active' => 'status-success',
            'maintenance' => 'status-pending',
            default => 'status-neutral',
        };
        $statusLabels = ['available' => 'Tersedia', 'maintenance' => 'Maintenance', 'inactive' => 'Nonaktif', 'active' => 'Tersedia'];
        $dayLabels = [0 => 'Minggu', 1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu'];
    @endphp

    <div class="dashboard-welcome compact-welcome">
        <div><p class="eyebrow">{{ $field->sport?->name ?? 'Kategori' }}</p><h2>{{ $field->name }}</h2><p>{{ $field->venue?->name }}</p></div>
        <div class="field-detail-actions">
            <a class="button button-secondary" href="{{ route('tenant.fields.edit', $field) }}">Edit lapangan</a>
            <span class="status-badge {{ $statusClass }}">{{ $statusLabels[$field->status] ?? $field->status }}</span>
        </div>
    </div>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Foto lapangan</h2><p>{{ $field->photos->count() }} foto tersimpan</p></div></div>
        @if ($field->photos->isEmpty())
            <div class="dashboard-empty-state"><strong>Belum ada foto</strong><span>Tambahkan foto dari halaman edit lapangan.</span></div>
        @else
            <div class="field-photo-grid field-detail-photos">
                @foreach ($field->photos as $photo)
                    <figure class="field-photo-item">
                        <img src="{{ Storage::disk('public')->url($photo->path) }}" alt="{{ $photo->alt_text ?: $field->name }}" loading="lazy" referrerpolicy="no-referrer">
                        <figcaption>{{ $photo->alt_text ?: $field->name }}</figcaption>
                    </figure>
                @endforeach
            </div>
        @endif
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Informasi lapangan</h2><p>Data operasional lapangan tenant</p></div></div>
        <dl class="field-detail-grid">
            <div><dt>Kategori olahraga</dt><dd>{{ $field->sport?->name ?? 'Kategori tidak tersedia' }}</dd></div>
            <div><dt>Permukaan</dt><dd>{{ $field->surface_type ?: 'Belum diatur' }}</dd></div>
            <div><dt>Kapasitas</dt><dd>{{ $field->capacity ? $field->capacity.' pemain' : 'Belum diatur' }}</dd></div>
            <div><dt>Ukuran</dt><dd>{{ $field->dimensions ?: 'Belum diatur' }}</dd></div>
            <div><dt>Status</dt><dd><span class="status-badge {{ $statusClass }}">{{ $statusLabels[$field->status] ?? $field->status }}</span></dd></div>
            <div class="field-detail-wide"><dt>Deskripsi</dt><dd>{{ $field->description ?: 'Belum ada deskripsi.' }}</dd></div>
        </dl>
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Fasilitas</h2><p>Fasilitas yang tersedia di lapangan</p></div></div>
        @if ($field->facilities->isEmpty())
            <div class="dashboard-empty-state"><strong>Belum ada fasilitas yang dipilih</strong></div>
        @else
            <div class="field-tag-list">
                @foreach ($field->facilities as $facility)
                    <span class="field-tag">{{ $facility->name }} @if (! $facility->is_active)<small>(nonaktif)</small>@endif</span>
                @endforeach
            </div>
        @endif
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Harga sewa</h2><p>Harga per jam, hari, jam, dan rentang tanggal</p></div></div>
        @if ($field->prices->isEmpty())
            <div class="dashboard-empty-state"><strong>Belum ada aturan harga</strong></div>
        @else
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead><tr><th>Jenis harga</th><th>Hari</th><th>Jam</th><th>Harga</th><th>Periode</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach ($field->prices as $price)
                        <tr>
                            <td>{{ ['hourly' => 'Per jam', 'weekday' => 'Weekday', 'weekend' => 'Weekend', 'specific_time' => 'Waktu tertentu'][$price->pricing_type] ?? $price->pricing_type }}</td>
                            <td>{{ $price->day_of_week === null ? 'Semua hari' : ($dayLabels[$price->day_of_week] ?? '—') }}</td>
                            <td>{{ substr($price->start_time, 0, 5) }}–{{ substr($price->end_time, 0, 5) }}</td>
                            <td>Rp {{ number_format((float) $price->price, 0, ',', '.') }}</td>
                            <td>{{ $price->valid_from ?: '—' }} – {{ $price->valid_until ?: '—' }}</td>
                            <td><span class="status-badge {{ $price->is_active ? 'status-success' : 'status-neutral' }}">{{ $price->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="dashboard-panel field-status-panel">
        <div class="dashboard-panel-heading"><div><h2>Status operasional</h2><p>Maintenance dan inactive tidak dapat dipilih untuk reservasi.</p></div></div>
        <div class="field-detail-actions">
            <form method="POST" action="{{ route('tenant.fields.status', $field) }}" class="field-status-form">
                @csrf
                @method('PATCH')
                <label class="sr-only" for="field-status">Status lapangan</label>
                <select id="field-status" name="status">
                    @foreach (['available' => 'Available', 'maintenance' => 'Maintenance', 'inactive' => 'Inactive'] as $value => $label)
                        <option value="{{ $value }}" @selected($field->status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="button button-secondary" type="submit">Perbarui status</button>
            </form>
            <form method="POST" action="{{ route('tenant.fields.destroy', $field) }}" onsubmit="return confirm('Arsipkan lapangan ini? Data reservasi historis tetap dipertahankan.')">
                @csrf
                @method('DELETE')
                <button class="button button-danger" type="submit">Arsipkan lapangan</button>
            </form>
        </div>
    </section>
@endsection
