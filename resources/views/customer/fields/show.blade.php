@extends('layouts.app')

@section('title', $field->name)

@section('content')
    @include('components.form-errors')

    <div class="dashboard-welcome compact-welcome">
        <div>
            <p class="eyebrow">{{ $field->tenant?->name }} · {{ $field->sport?->name }}</p>
            <h2>{{ $field->name }}</h2>
            <p>{{ $field->venue?->name }} · {{ $field->venue?->address }}</p>
        </div>
        <span class="status-badge status-success">Tersedia untuk dipesan</span>
    </div>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Foto lapangan</h2><p>Foto dan informasi fasilitas lapangan</p></div></div>
        @if ($field->photos->isEmpty())
            <div class="dashboard-empty-state"><strong>Foto belum tersedia</strong></div>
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
        <div class="dashboard-panel-heading"><div><h2>Informasi lapangan</h2><p>{{ $field->venue?->name }} · {{ $field->tenant?->name }}</p></div></div>
        <dl class="field-detail-grid">
            <div><dt>Olahraga</dt><dd>{{ $field->sport?->name ?? '—' }}</dd></div>
            <div><dt>Permukaan</dt><dd>{{ $field->surface_type ?: 'Belum diatur' }}</dd></div>
            <div><dt>Kapasitas</dt><dd>{{ $field->capacity ? $field->capacity.' pemain' : 'Belum diatur' }}</dd></div>
            <div><dt>Ukuran</dt><dd>{{ $field->dimensions ?: 'Belum diatur' }}</dd></div>
            <div><dt>Telepon tempat</dt><dd>{{ $field->venue?->phone ?: 'Belum diisi' }}</dd></div>
            <div class="field-detail-wide"><dt>Deskripsi</dt><dd>{{ $field->description ?: 'Belum ada deskripsi lapangan.' }}</dd></div>
        </dl>
        <div class="field-tag-list customer-facility-list">
            @forelse ($field->facilities as $facility)
                <span class="field-tag">{{ $facility->name }}</span>
            @empty
                <span class="muted">Fasilitas belum dicantumkan.</span>
            @endforelse
        </div>
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Harga sewa</h2><p>Harga final mengikuti tarif dan waktu yang dipilih.</p></div></div>
        <div class="dashboard-table-wrap">
            <table class="dashboard-table">
                <thead><tr><th>Aturan</th><th>Waktu</th><th>Harga/jam</th></tr></thead>
                <tbody>
                @forelse ($field->prices->sortBy('price') as $price)
                    <tr>
                        <td>{{ ['hourly' => 'Tarif per jam', 'weekday' => 'Weekday', 'weekend' => 'Weekend', 'specific_time' => 'Waktu tertentu'][$price->pricing_type] ?? $price->pricing_type }}</td>
                        <td>{{ substr((string) $price->start_time, 0, 5) }}–{{ substr((string) $price->end_time, 0, 5) }} @if ($price->day_of_week !== null) · hari {{ ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'][$price->day_of_week] ?? '' }} @endif</td>
                        <td>Rp {{ number_format((float) $price->price, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">Harga sewa belum tersedia. Silakan hubungi tempat olahraga.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="dashboard-panel customer-booking-panel">
        <div class="dashboard-panel-heading">
            <div><h2>Pesan lapangan</h2><p>Pilih tanggal, durasi, dan slot waktu yang tersedia. Zona waktu {{ config('app.timezone') }}.</p></div>
        </div>
        <form
            id="customer-booking-form"
            class="form-grid customer-booking-form"
            method="POST"
            action="{{ route('customer.fields.reservations.store', $field) }}"
            data-availability-url="{{ route('customer.fields.availability', $field) }}"
            data-quote-url="{{ route('customer.fields.quote', $field) }}"
        >
            @csrf
            <label>
                Tanggal bermain
                <input id="booking-date" type="date" name="date" min="{{ now(config('app.timezone'))->format('Y-m-d') }}" value="{{ old('date', now(config('app.timezone'))->format('Y-m-d')) }}" required>
            </label>
            <label>
                Durasi
                <select id="booking-duration" name="duration_minutes" required>
                    @for ($minutes = $minimumDuration; $minutes <= $maximumDuration; $minutes += $durationStep)
                        <option value="{{ $minutes }}" @selected((int) old('duration_minutes', $minimumDuration) === $minutes)>{{ $minutes }} menit</option>
                    @endfor
                </select>
            </label>
            <label>
                Jam mulai tersedia
                <select id="booking-start-time" name="start_time" required disabled>
                    <option value="">Pilih tanggal dan durasi terlebih dahulu</option>
                </select>
            </label>
            <label class="form-grid-wide">
                Catatan tambahan (opsional)
                <textarea name="customer_note" maxlength="1000" rows="3">{{ old('customer_note') }}</textarea>
            </label>
            <div id="booking-slots-status" class="customer-booking-feedback" role="status" aria-live="polite">Memuat slot tersedia...</div>
            <div id="booking-quote" class="customer-booking-quote" aria-live="polite">
                <strong>Pilih slot untuk melihat rincian biaya.</strong>
            </div>
            <div class="form-grid-action customer-booking-action">
                <button id="booking-submit" class="button button-primary" type="submit" disabled>Konfirmasi reservasi</button>
            </div>
        </form>
        <p class="muted">Reservasi awal berstatus menunggu pembayaran. Slot ditahan sementara selama {{ config('reservations.payment_hold_minutes') }} menit; pembayaran belum diproses pada tahap ini.</p>
    </section>
@endsection
