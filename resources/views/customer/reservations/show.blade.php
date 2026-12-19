@extends('layouts.app')

@section('title', 'Detail Reservasi')

@section('content')
    @include('components.form-errors')

    @php
        $detail = $reservation->details->first();
        $field = $detail?->field;
        $snapshot = $detail?->pricing_snapshot ?? [];
        $statusLabels = [
            'pending_payment' => 'Menunggu pembayaran',
            'pending_confirmation' => 'Menunggu verifikasi',
            'confirmed' => 'Dikonfirmasi',
            'rejected' => 'Ditolak',
            'cancelled' => 'Dibatalkan',
            'cancelled_by_customer' => 'Dibatalkan',
            'cancelled_by_admin' => 'Dibatalkan',
            'canceled' => 'Dibatalkan',
            'completed' => 'Selesai',
            'expired' => 'Kedaluwarsa',
        ];
        $paymentStatusLabels = [
            'unpaid' => 'Belum dibayar',
            'waiting_verification' => 'Menunggu verifikasi',
            'cash_due' => 'Menunggu pembayaran tunai',
            'paid' => 'Lunas',
            'verified' => 'Terverifikasi',
            'rejected' => 'Ditolak',
            'expired' => 'Kedaluwarsa',
        ];
        $hasCreationEvent = $statusHistory->contains(
            fn ($event) => $event->action === 'reservation.status_changed'
                && ($event->metadata['reason'] ?? null) === 'reservation_created'
        );
        $reservationStatusClass = in_array($reservation->status, ['confirmed', 'completed'], true)
            ? 'status-success'
            : (str_starts_with($reservation->status, 'pending')
                ? 'status-pending'
                : ($reservation->status === 'rejected' ? 'status-danger' : 'status-neutral'));
    @endphp

    @if (session('status'))
        <div class="notice notice-success" role="status">{{ session('status') }}</div>
    @endif

    <div class="dashboard-welcome compact-welcome">
        <div>
            <p class="eyebrow">Kode reservasi {{ $reservation->reservation_code }}</p>
            <h2>Detail reservasi</h2>
            <p>{{ $field?->tenant?->name ?? 'Tempat olahraga' }} · {{ $field?->name ?? 'Lapangan' }}</p>
        </div>
        <span class="status-badge {{ $reservationStatusClass }}">{{ $statusLabels[$reservation->status] ?? str_replace('_', ' ', ucfirst($reservation->status)) }}</span>
    </div>

    @if ($field?->photos->isNotEmpty())
        <div class="field-photo-grid field-detail-photos">
            @foreach ($field->photos as $photo)
                <figure class="field-photo-item">
                    <img src="{{ Storage::disk('public')->url($photo->path) }}" alt="{{ $photo->alt_text ?: $field->name }}" loading="lazy" referrerpolicy="no-referrer">
                    <figcaption>{{ $photo->alt_text ?: $field->name }}</figcaption>
                </figure>
            @endforeach
        </div>
    @endif

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading">
            <div><h2>Jadwal dan informasi reservasi</h2><p>Waktu ditampilkan dalam zona {{ config('app.timezone') }}.</p></div>
        </div>
        <dl class="field-detail-grid">
            <div><dt>Tempat olahraga</dt><dd>{{ $field?->tenant?->name ?? '—' }}</dd></div>
            <div><dt>Lokasi</dt><dd>{{ $field?->venue?->name ?? '—' }}{{ $field?->venue?->address ? ' · '.$field->venue->address : '' }}</dd></div>
            <div><dt>Lapangan</dt><dd>{{ $field?->name ?? 'Lapangan tidak tersedia' }}</dd></div>
            <div><dt>Jenis olahraga</dt><dd>{{ $field?->sport?->name ?? '—' }}</dd></div>
            <div><dt>Tanggal pemesanan</dt><dd>{{ $reservation->created_at?->timezone(config('app.timezone'))->translatedFormat('l, d F Y H:i') ?? '—' }}</dd></div>
            <div><dt>Tanggal bermain</dt><dd>{{ $reservation->start_datetime->timezone(config('app.timezone'))->translatedFormat('l, d F Y') }}</dd></div>
            <div><dt>Jam mulai dan selesai</dt><dd>{{ $reservation->start_datetime->timezone(config('app.timezone'))->format('H:i') }}–{{ $reservation->end_datetime->timezone(config('app.timezone'))->format('H:i') }}</dd></div>
            <div><dt>Durasi</dt><dd>{{ $detail?->duration_minutes ?? $reservation->start_datetime->diffInMinutes($reservation->end_datetime) }} menit</dd></div>
            <div><dt>Status reservasi</dt><dd>{{ $statusLabels[$reservation->status] ?? str_replace('_', ' ', ucfirst($reservation->status)) }}</dd></div>
            <div><dt>Status pembayaran</dt><dd>{{ $paymentStatusLabels[$payment?->status] ?? 'Belum dibuat' }}</dd></div>
            <div><dt>Metode pembayaran</dt><dd>{{ $payment?->method_snapshot['display_name'] ?? ($payment?->payment_method === 'unselected' ? 'Belum dipilih' : ($payment?->payment_method ? str_replace('_', ' ', ucfirst($payment->payment_method)) : '—')) }}</dd></div>
            <div><dt>Total tagihan</dt><dd>Rp {{ number_format((float) $reservation->total_amount, 0, ',', '.') }}</dd></div>
            @if ($reservation->hold_expires_at)
                <div class="field-detail-wide"><dt>Batas penahanan slot</dt><dd>{{ $reservation->hold_expires_at->timezone(config('app.timezone'))->format('d M Y H:i') }}</dd></div>
            @endif
            @if ($reservation->customer_note)
                <div class="field-detail-wide"><dt>Catatan pelanggan</dt><dd>{{ $reservation->customer_note }}</dd></div>
            @endif
        </dl>

        <div class="dashboard-table-wrap customer-price-breakdown">
            <table class="dashboard-table">
                <thead><tr><th>Periode harga</th><th>Tarif/jam</th><th>Durasi</th><th>Subtotal</th></tr></thead>
                <tbody>
                @foreach (($snapshot['lines'] ?? []) as $line)
                    <tr>
                        <td>{{ substr($line['starts_at'], 11, 5) }}–{{ substr($line['ends_at'], 11, 5) }} · {{ $line['pricing_type'] }}</td>
                        <td>Rp {{ number_format((float) $line['unit_price_per_hour'], 0, ',', '.') }}</td>
                        <td>{{ $line['duration_minutes'] }} menit</td>
                        <td>Rp {{ number_format((float) $line['amount'], 0, ',', '.') }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr><th colspan="3">Total</th><th>Rp {{ number_format((float) $reservation->total_amount, 0, ',', '.') }}</th></tr></tfoot>
            </table>
        </div>

        @if (in_array($reservation->status, ['pending_payment', 'pending_confirmation'], true))
            <a class="button button-primary" href="{{ route('customer.payments.invoice', $reservation) }}">Lihat tagihan dan pembayaran</a>
        @endif
        @if ($payment)
            <p class="muted">Kode transaksi: <a href="{{ route('customer.payments.show', $payment) }}">{{ $payment->transaction_code }}</a></p>
        @endif
        @if ($reservation->status === 'pending_payment')
            <form method="POST" action="{{ route('customer.reservations.cancel', $reservation) }}" class="customer-cancel-form" onsubmit="return confirm('Batalkan reservasi ini dan lepaskan slot?')">
                @csrf
                @method('PATCH')
                <button class="button button-danger" type="submit">Batalkan reservasi</button>
            </form>
        @endif
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Riwayat perubahan status</h2><p>Catatan perubahan sejak pemesanan, pembayaran, dan pembatalan.</p></div></div>
        <ol class="reservation-status-history">
            @if (! $hasCreationEvent)
                <li>
                    <time datetime="{{ $reservation->created_at?->toIso8601String() }}">{{ $reservation->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}</time>
                    <strong>Reservasi dibuat</strong>
                    <span>Status awal: {{ $statusLabels['pending_payment'] }}</span>
                </li>
            @endif
            @forelse ($statusHistory as $event)
                @php
                    $metadata = $event->metadata ?? [];
                    $historyLabel = match ($event->action) {
                        'reservation.status_changed' => ($metadata['reason'] ?? null) === 'reservation_created'
                            ? 'Reservasi dibuat'
                            : 'Status reservasi diperbarui',
                        'payment.proof.submitted' => 'Bukti pembayaran dikirim',
                        'payment.proof.replaced' => 'Bukti pembayaran diganti',
                        'payment.cash.selected' => 'Pembayaran tunai dipilih',
                        'payment.verified' => 'Pembayaran diverifikasi',
                        'payment.rejected' => 'Pembayaran ditolak',
                        'payment.expired' => 'Pembayaran kedaluwarsa',
                        default => str_replace('.', ' ', ucfirst($event->action)),
                    };
                    $fromStatus = $metadata['from_status'] ?? null;
                    $toStatus = $metadata['to_status'] ?? $metadata['payment_status'] ?? null;
                @endphp
                <li>
                    <time datetime="{{ $event->created_at?->toIso8601String() }}">{{ $event->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}</time>
                    <strong>{{ $historyLabel }}</strong>
                    @if ($fromStatus || $toStatus)
                        <span>
                            @if ($fromStatus){{ $statusLabels[$fromStatus] ?? $paymentStatusLabels[$fromStatus] ?? str_replace('_', ' ', ucfirst($fromStatus)) }}@endif
                            @if ($fromStatus && $toStatus) → @endif
                            @if ($toStatus){{ $statusLabels[$toStatus] ?? $paymentStatusLabels[$toStatus] ?? str_replace('_', ' ', ucfirst($toStatus)) }}@endif
                        </span>
                    @endif
                    @if ($event->action === 'payment.rejected' && isset($metadata['reason']))
                        <span>Alasan: {{ $metadata['reason'] }}</span>
                    @endif
                </li>
            @empty
                @if ($hasCreationEvent)
                    <li>
                        <time datetime="{{ $reservation->created_at?->toIso8601String() }}">{{ $reservation->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}</time>
                        <strong>Reservasi dibuat</strong>
                        <span>Status awal: {{ $statusLabels['pending_payment'] }}</span>
                    </li>
                @endif
            @endforelse
        </ol>
    </section>

    <a class="button button-secondary" href="{{ route('customer.reservations.index') }}">Kembali ke riwayat reservasi</a>
@endsection
