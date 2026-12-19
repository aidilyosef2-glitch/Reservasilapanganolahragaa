@extends('layouts.app')

@section('title', 'Reservasi Saya')

@section('content')
    @include('components.form-errors')

    @php
        $reservationStatusLabels = [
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
    @endphp

    <div class="dashboard-welcome compact-welcome">
        <div><p class="eyebrow">Riwayat pemesanan</p><h2>Reservasi saya</h2><p>Riwayat reservasi dari seluruh tempat olahraga yang Anda pesan.</p></div>
        <a class="button button-primary" href="{{ route('customer.fields.index') }}">Cari lapangan</a>
    </div>

    <section class="dashboard-filter-panel">
        <form method="GET" action="{{ route('customer.reservations.index') }}" class="dashboard-filter-form">
            <label>Pencarian
                <input class="filter-search" type="search" name="q" value="{{ $filters['q'] }}" maxlength="120" placeholder="Kode reservasi atau nama lapangan">
            </label>
            <label>Status
                <select name="status">
                    <option value="">Semua reservasi</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $reservationStatusLabels[$status] ?? str_replace('_', ' ', ucfirst($status)) }}</option>
                    @endforeach
                </select>
            </label>
            <label>Dari tanggal<input type="date" name="from" value="{{ $filters['from'] }}"></label>
            <label>Sampai tanggal<input type="date" name="to" value="{{ $filters['to'] }}"></label>
            <button class="button button-secondary" type="submit">Terapkan filter</button>
            <a class="filter-reset" href="{{ route('customer.reservations.index') }}">Reset</a>
        </form>
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading">
            <div><h2>Riwayat reservasi</h2><p>{{ number_format($reservations->total(), 0, ',', '.') }} reservasi ditemukan</p></div>
        </div>
        @if ($reservations->isEmpty())
            <div class="dashboard-empty-state"><strong>Belum ada reservasi yang sesuai</strong><span>Ubah pencarian atau filter, atau cari lapangan untuk membuat reservasi.</span></div>
        @else
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead>
                    <tr>
                        <th>Kode reservasi</th>
                        <th>Tenant</th>
                        <th>Lapangan</th>
                        <th>Olahraga</th>
                        <th>Tanggal dan jam bermain</th>
                        <th>Durasi</th>
                        <th>Total biaya</th>
                        <th>Status reservasi</th>
                        <th>Status pembayaran</th>
                        <th>Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($reservations as $reservation)
                        @php
                            $detail = $reservation->details->first();
                            $payment = $reservation->payments->first();
                            $reservationStatusClass = in_array($reservation->status, ['confirmed', 'completed'], true)
                                ? 'status-success'
                                : (str_starts_with($reservation->status, 'pending')
                                    ? 'status-pending'
                                    : ($reservation->status === 'rejected' ? 'status-danger' : 'status-neutral'));
                            $paymentStatusClass = in_array($payment?->status, ['paid', 'verified'], true)
                                ? 'status-success'
                                : (in_array($payment?->status, ['unpaid', 'waiting_verification', 'cash_due'], true)
                                    ? 'status-pending'
                                    : ($payment?->status === 'rejected' ? 'status-danger' : 'status-neutral'));
                        @endphp
                        <tr>
                            <td><strong>{{ $reservation->reservation_code }}</strong></td>
                            <td>{{ $detail?->field?->tenant?->name ?? 'Tempat olahraga' }}</td>
                            <td>{{ $detail?->field?->name ?? 'Lapangan tidak tersedia' }}</td>
                            <td>{{ $detail?->field?->sport?->name ?? '—' }}</td>
                            <td>{{ $reservation->start_datetime->timezone(config('app.timezone'))->format('d M Y H:i') }}–{{ $reservation->end_datetime->timezone(config('app.timezone'))->format('H:i') }}</td>
                            <td>{{ $detail?->duration_minutes ?? $reservation->start_datetime->diffInMinutes($reservation->end_datetime) }} menit</td>
                            <td>Rp {{ number_format((float) $reservation->total_amount, 0, ',', '.') }}</td>
                            <td><span class="status-badge {{ $reservationStatusClass }}">{{ $reservationStatusLabels[$reservation->status] ?? str_replace('_', ' ', ucfirst($reservation->status)) }}</span></td>
                            <td><span class="status-badge {{ $paymentStatusClass }}">{{ $paymentStatusLabels[$payment?->status] ?? 'Belum dibuat' }}</span></td>
                            <td><a class="table-action" href="{{ route('customer.reservations.show', $reservation) }}">Detail</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $reservations->links() }}</div>
        @endif
    </section>
@endsection
