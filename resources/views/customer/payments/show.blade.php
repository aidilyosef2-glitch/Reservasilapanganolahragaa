@extends('layouts.app')

@section('title', 'Detail Transaksi')

@section('content')
    <section class="dashboard-panel">
        <div class="dashboard-panel-heading">
            <div><p class="eyebrow">Transaksi</p><h2>{{ $payment->transaction_code }}</h2><p>Reservasi {{ $payment->reservation?->reservation_code ?? '—' }}</p></div>
            <span class="status-badge {{ in_array($payment->status, ['paid', 'verified'], true) ? 'status-success' : 'status-pending' }}">{{ str_replace('_', ' ', ucfirst($payment->status)) }}</span>
        </div>
        <dl class="field-detail-grid">
            <div><dt>Tempat olahraga</dt><dd>{{ $payment->reservation?->tenant?->name ?? '—' }}</dd></div>
            <div><dt>Metode</dt><dd>{{ $payment->method_snapshot['display_name'] ?? ucfirst($payment->payment_method) }}</dd></div>
            <div><dt>Tagihan</dt><dd>Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}</dd></div>
            <div><dt>Nominal dibayar</dt><dd>{{ $payment->amount_paid === null ? 'Belum dicatat' : 'Rp '.number_format((float) $payment->amount_paid, 0, ',', '.') }}</dd></div>
            <div><dt>Referensi</dt><dd>{{ $payment->reference ?: '—' }}</dd></div>
            <div><dt>Waktu pembayaran</dt><dd>{{ $payment->paid_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? 'Belum dicatat' }}</dd></div>
            @if ($payment->rejection_reason)
                <div class="field-detail-wide"><dt>Alasan penolakan</dt><dd>{{ $payment->rejection_reason }}</dd></div>
            @endif
        </dl>
        @if ($payment->proof_path)
            <a class="button button-secondary" href="{{ route('customer.payments.proof', $payment) }}">Lihat bukti pembayaran</a>
        @endif
        @if ($payment->reservation)
            <a class="button button-secondary" href="{{ route('customer.payments.invoice', $payment->reservation) }}">Kembali ke tagihan</a>
        @endif
    </section>
@endsection
