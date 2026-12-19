@extends('layouts.tenant-admin')

@section('title', 'Detail Reservasi')
@section('page-heading', 'Detail Reservasi')

@section('content')
    @php
        $statusLabels = [
            'pending_payment' => 'Menunggu pembayaran',
            'pending_confirmation' => 'Menunggu konfirmasi',
            'confirmed' => 'Dikonfirmasi',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            'canceled' => 'Dibatalkan',
            'cancelled_by_customer' => 'Dibatalkan pelanggan',
            'cancelled_by_admin' => 'Dibatalkan admin',
            'rejected' => 'Ditolak',
            'expired' => 'Kedaluwarsa',
        ];
    @endphp

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading">
            <div><h2>{{ $reservation->reservation_code }}</h2><p>Informasi reservasi milik {{ $tenant->name }}</p></div>
            <span class="status-badge status-{{ in_array($reservation->status, ['confirmed', 'completed'], true) ? 'success' : (str_starts_with($reservation->status, 'pending') ? 'pending' : 'danger') }}">
                {{ $statusLabels[$reservation->status] ?? $reservation->status }}
            </span>
        </div>
        <dl class="tenant-reservation-details">
            <div><dt>Pelanggan</dt><dd>{{ $reservation->customer?->name ?? 'Tidak tersedia' }}</dd></div>
            <div><dt>Email pelanggan</dt><dd>{{ $reservation->customer?->email ?? 'Tidak tersedia' }}</dd></div>
            <div><dt>Waktu reservasi</dt><dd>{{ $reservation->start_datetime->timezone(config('app.timezone'))->format('d M Y H:i') }}–{{ $reservation->end_datetime->timezone(config('app.timezone'))->format('H:i') }}</dd></div>
            <div><dt>Total harga</dt><dd>Rp {{ number_format((float) $reservation->total_amount, 0, ',', '.') }}</dd></div>
        </dl>
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Lapangan yang dipesan</h2><p>Rincian jadwal dan harga</p></div></div>
        @forelse ($reservation->details as $detail)
            <div class="reservation-detail-row">
                <div><strong>{{ $detail->field?->name ?? 'Lapangan tidak tersedia' }}</strong><span>{{ $detail->start_datetime->timezone(config('app.timezone'))->format('d M Y H:i') }}–{{ $detail->end_datetime->timezone(config('app.timezone'))->format('H:i') }}</span></div>
                <strong>Rp {{ number_format((float) $detail->subtotal, 0, ',', '.') }}</strong>
            </div>
        @empty
            <div class="dashboard-empty-state"><strong>Rincian lapangan tidak tersedia</strong></div>
        @endforelse
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Riwayat pembayaran</h2><p>Status pembayaran reservasi ini</p></div></div>
        @forelse ($reservation->payments as $payment)
            <div class="reservation-detail-row">
                <div>
                    <strong>{{ $payment->paymentMethod?->display_name ?? ucfirst($payment->payment_method) }}</strong>
                    <span>{{ $payment->transaction_code ?? 'Transaksi lama' }} · {{ $payment->created_at->timezone(config('app.timezone'))->format('d M Y H:i') }} · {{ $payment->reference ?: 'Tanpa referensi' }}</span>
                </div>
                <div class="reservation-payment-value">
                    <strong>Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}</strong>
                    <span class="status-badge status-{{ in_array($payment->status, ['paid', 'verified'], true) ? 'success' : (in_array($payment->status, ['unpaid', 'waiting_verification', 'cash_due'], true) ? 'pending' : ($payment->status === 'rejected' ? 'danger' : 'neutral')) }}">{{ str_replace('_', ' ', ucfirst($payment->status)) }}</span>
                </div>
                @if ($payment->proof_path)
                    <a class="table-action" href="{{ route('tenant.payments.proof', $payment) }}">Lihat bukti</a>
                @endif
            </div>
        @empty
            <div class="dashboard-empty-state"><strong>Belum ada pembayaran</strong></div>
        @endforelse
    </section>

    <a class="button button-secondary" href="{{ route('tenant.dashboard', request()->query()) }}#recent-reservations">Kembali ke dashboard</a>
@endsection
