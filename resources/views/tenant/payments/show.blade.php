@extends('layouts.tenant-admin')

@section('title', 'Detail Verifikasi Pembayaran')
@section('page-heading', 'Detail Verifikasi Pembayaran')

@section('content')
    @include('components.form-errors')

    @php
        $detail = $payment->reservation?->details->first();
        $statusLabels = [
            'unpaid' => 'Belum dibayar',
            'waiting_verification' => 'Menunggu verifikasi',
            'cash_due' => 'Menunggu pembayaran tunai',
            'paid' => 'Berhasil',
            'verified' => 'Terverifikasi',
            'rejected' => 'Ditolak',
            'expired' => 'Kedaluwarsa',
        ];
        $canReview = in_array($payment->status, ['waiting_verification', 'cash_due'], true)
            && $payment->reservation?->status === 'pending_confirmation';
        $statusClass = in_array($payment->status, ['paid', 'verified'], true)
            ? 'status-success'
            : (in_array($payment->status, ['waiting_verification', 'cash_due'], true)
                ? 'status-pending'
                : ($payment->status === 'rejected' ? 'status-danger' : 'status-neutral'));
    @endphp

    @if (session('status'))
        <div class="notice notice-success" role="status">{{ session('status') }}</div>
    @endif

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading">
            <div>
                <p class="eyebrow">{{ $tenant->name }}</p>
                <h2>{{ $payment->transaction_code ?? 'Transaksi lama' }}</h2>
                <p>Reservasi {{ $payment->reservation?->reservation_code ?? '—' }}</p>
            </div>
            <span class="status-badge {{ $statusClass }}">{{ $statusLabels[$payment->status] ?? str_replace('_', ' ', ucfirst($payment->status)) }}</span>
        </div>

        <dl class="field-detail-grid">
            <div><dt>Pelanggan</dt><dd>{{ $payment->customer?->name ?? '—' }} · {{ $payment->customer?->email ?? '' }}</dd></div>
            <div><dt>Lapangan</dt><dd>{{ $detail?->field?->name ?? '—' }}</dd></div>
            <div><dt>Tanggal bermain</dt><dd>{{ $payment->reservation?->start_datetime?->timezone(config('app.timezone'))->translatedFormat('l, d F Y') ?? '—' }}</dd></div>
            <div><dt>Jam bermain</dt><dd>{{ $payment->reservation?->start_datetime?->timezone(config('app.timezone'))->format('H:i') ?? '—' }}–{{ $payment->reservation?->end_datetime?->timezone(config('app.timezone'))->format('H:i') ?? '—' }}</dd></div>
            <div><dt>Metode</dt><dd>{{ $payment->method_snapshot['display_name'] ?? $payment->paymentMethod?->display_name ?? ucfirst($payment->payment_method) }}</dd></div>
            <div><dt>Tanggal transaksi</dt><dd>{{ $payment->paid_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? $payment->updated_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? $payment->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}</dd></div>
            <div><dt>Total tagihan</dt><dd>Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}</dd></div>
            <div><dt>Nominal dibayar</dt><dd>{{ $payment->amount_paid === null ? 'Belum dicatat' : 'Rp '.number_format((float) $payment->amount_paid, 0, ',', '.') }}</dd></div>
            <div><dt>Referensi pembayaran</dt><dd>{{ $payment->reference ?: '—' }}</dd></div>
            @if ($payment->verified_at)
                <div><dt>Diproses pada</dt><dd>{{ $payment->verified_at->timezone(config('app.timezone'))->format('d M Y H:i') }}{{ $payment->verifier ? ' oleh '.$payment->verifier->name : '' }}</dd></div>
            @endif
            @if ($payment->rejection_reason)
                <div class="field-detail-wide"><dt>Alasan penolakan</dt><dd>{{ $payment->rejection_reason }}</dd></div>
            @endif
            @if ($payment->notes)
                <div class="field-detail-wide"><dt>Catatan petugas</dt><dd>{{ $payment->notes }}</dd></div>
            @endif
        </dl>

        @if ($payment->proof_path)
            <p><a class="button button-secondary" href="{{ route('tenant.payments.proof', $payment) }}" target="_blank" rel="noopener">Lihat bukti pembayaran</a></p>
        @elseif ($payment->status === 'waiting_verification')
            <div class="notice notice-warning" role="status">Belum ada bukti pembayaran pada transaksi ini.</div>
        @endif

        @if ($canReview)
            <div class="payment-review-actions">
                <form method="POST" action="{{ route('tenant.payments.verify', $payment) }}" class="dashboard-form-grid" onsubmit="return confirm('{{ $payment->status === 'cash_due' ? 'Konfirmasi bahwa pembayaran tunai sudah diterima dan reservasi akan dikonfirmasi?' : 'Konfirmasi bahwa pembayaran sudah diterima dan reservasi akan dikonfirmasi?' }}')">
                    @csrf
                    <h3>{{ $payment->status === 'cash_due' ? 'Catat penerimaan tunai' : 'Verifikasi pembayaran' }}</h3>
                    <label>Catatan petugas (opsional)<textarea name="notes" rows="2" maxlength="1000">{{ old('notes') }}</textarea></label>
                    <button class="button button-primary" type="submit">{{ $payment->status === 'cash_due' ? 'Pembayaran tunai diterima' : 'Terima dan konfirmasi reservasi' }}</button>
                </form>

                <form method="POST" action="{{ route('tenant.payments.reject', $payment) }}" class="dashboard-form-grid" onsubmit="return confirm('Tolak pembayaran ini? Reservasi akan ditolak dan slot dilepas.')">
                    @csrf
                    <h3>Tolak pembayaran</h3>
                    <label>Alasan penolakan (wajib)
                        <textarea name="rejection_reason" rows="3" minlength="5" maxlength="1000" required>{{ old('rejection_reason') }}</textarea>
                    </label>
                    <label>Catatan petugas (opsional)<textarea name="notes" rows="2" maxlength="1000">{{ old('notes') }}</textarea></label>
                    <button class="button button-danger" type="submit">Tolak dan lepaskan slot</button>
                </form>
            </div>
        @elseif (in_array($payment->status, ['waiting_verification', 'cash_due'], true))
            <div class="notice notice-warning" role="status">Transaksi tidak dapat diproses karena status reservasinya sudah berubah.</div>
        @else
            <p class="muted">Transaksi ini sudah diproses. Keputusan verifikasi tidak dapat diulang.</p>
        @endif

        <a class="button button-secondary" href="{{ route('tenant.payments.index') }}">Kembali ke daftar transaksi</a>
    </section>
@endsection
