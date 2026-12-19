@extends('layouts.app')

@section('title', 'Tagihan Reservasi')

@section('content')
    @include('components.form-errors')

    @php
        $detail = $details->first();
        $snapshot = $detail?->pricing_snapshot ?? [];
        $statusLabels = [
            'unpaid' => 'Belum dibayar',
            'waiting_verification' => 'Menunggu verifikasi',
            'cash_due' => 'Menunggu pembayaran tunai',
            'paid' => 'Lunas',
            'verified' => 'Terverifikasi',
            'rejected' => 'Ditolak',
            'expired' => 'Kedaluwarsa',
        ];
        $canSubmit = in_array($reservation->status, ['pending_payment', 'pending_confirmation'], true)
            && in_array($payment->status, ['unpaid', 'waiting_verification', 'rejected'], true);
    @endphp

    <div class="dashboard-welcome compact-welcome">
        <div>
            <p class="eyebrow">Kode reservasi {{ $reservation->reservation_code }}</p>
            <h2>Tagihan reservasi</h2>
            <p>{{ $detail?->field?->tenant?->name ?? 'Tempat olahraga' }} · {{ $detail?->field?->name ?? 'Lapangan' }}</p>
        </div>
        <span class="status-badge {{ in_array($payment->status, ['paid', 'verified'], true) ? 'status-success' : (in_array($payment->status, ['unpaid', 'waiting_verification', 'cash_due'], true) ? 'status-pending' : 'status-neutral') }}">
            {{ $statusLabels[$payment->status] ?? $payment->status }}
        </span>
    </div>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading">
            <div><h2>Rincian tagihan</h2><p>Kode transaksi {{ $payment->transaction_code }}</p></div>
        </div>
        <dl class="field-detail-grid">
            <div><dt>Tempat olahraga</dt><dd>{{ $detail?->field?->tenant?->name ?? '—' }}</dd></div>
            <div><dt>Lapangan</dt><dd>{{ $detail?->field?->name ?? '—' }}</dd></div>
            <div><dt>Tanggal bermain</dt><dd>{{ $reservation->start_datetime->timezone(config('app.timezone'))->translatedFormat('l, d F Y') }}</dd></div>
            <div><dt>Jam</dt><dd>{{ $reservation->start_datetime->timezone(config('app.timezone'))->format('H:i') }}–{{ $reservation->end_datetime->timezone(config('app.timezone'))->format('H:i') }}</dd></div>
            <div><dt>Durasi</dt><dd>{{ $detail?->duration_minutes ?? $reservation->start_datetime->diffInMinutes($reservation->end_datetime) }} menit</dd></div>
            <div><dt>Status pembayaran</dt><dd>{{ $statusLabels[$payment->status] ?? $payment->status }}</dd></div>
            @if ($reservation->status === 'pending_payment' && $reservation->hold_expires_at)
                <div class="field-detail-wide"><dt>Batas pembayaran</dt><dd>{{ $reservation->hold_expires_at->timezone(config('app.timezone'))->format('d M Y H:i') }} ({{ config('reservations.payment_hold_minutes') }} menit sejak reservasi dibuat)</dd></div>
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
                <tfoot><tr><th colspan="3">Total tagihan</th><th>Rp {{ number_format((float) $reservation->total_amount, 0, ',', '.') }}</th></tr></tfoot>
            </table>
        </div>
    </section>

    @if ($payment->status === 'waiting_verification')
        <div class="notice notice-info" role="status">Bukti pembayaran telah diterima. Pembayaran belum lunas sampai diverifikasi petugas.</div>
    @elseif ($payment->status === 'cash_due')
        <div class="notice notice-info" role="status">Pembayaran tunai menunggu pencatatan petugas di lokasi. Reservasi belum dianggap lunas.</div>
    @elseif ($payment->status === 'paid' || $payment->status === 'verified')
        <div class="notice notice-success" role="status">Pembayaran sudah diverifikasi. Reservasi Anda telah dikonfirmasi.</div>
    @elseif ($payment->status === 'rejected')
        <div class="notice notice-error" role="alert">
            <strong>Pembayaran ditolak.</strong>
            <span>{{ $payment->rejection_reason ?: 'Hubungi tenant untuk informasi lebih lanjut.' }}</span>
            <span>Slot reservasi tetap ditahan. Periksa alasannya lalu kirim ulang atau ganti bukti pembayaran untuk melanjutkan.</span>
        </div>
    @elseif ($payment->status === 'expired' || $reservation->status === 'expired')
        <div class="notice notice-warning" role="status">Batas pembayaran berakhir. Slot sudah dilepas dan tagihan ini tidak dapat dibayar.</div>
    @endif

    @if ($canSubmit && $paymentMethods->isNotEmpty())
        <section class="dashboard-panel">
            <div class="dashboard-panel-heading">
                <div><h2>Pilih metode pembayaran</h2><p>Nominal tagihan diambil dari reservasi tersimpan dan tidak dapat diubah dari formulir.</p></div>
            </div>
            <div class="payment-method-grid">
                @foreach ($paymentMethods as $method)
                    @php
                        $methodDetails = $method->details ?? [];
                        $sameMethodProof = (int) $payment->payment_method_id === (int) $method->id && $payment->proof_path;
                    @endphp
                    <article class="payment-method-card">
                        <h3>{{ $method->display_name }}</h3>
                        @if ($method->method_type === 'bank_transfer')
                            <dl class="field-detail-grid">
                                <div><dt>Bank</dt><dd>{{ $methodDetails['bank_name'] ?? '—' }}</dd></div>
                                <div><dt>Nomor rekening</dt><dd>{{ $methodDetails['account_number'] ?? '—' }}</dd></div>
                                <div><dt>Atas nama</dt><dd>{{ $methodDetails['account_holder'] ?? '—' }}</dd></div>
                            </dl>
                        @elseif ($method->method_type === 'qris')
                            <p>Penyedia: {{ $methodDetails['provider_name'] ?? 'QRIS' }}</p>
                            @if ($method->qris_image_path)
                                <img class="payment-qris-image" src="{{ route('customer.payments.methods.qris', $method) }}" alt="QRIS {{ $method->display_name }}">
                            @endif
                        @else
                            <p>Bayar tunai langsung di lokasi. Petugas perlu mencatat penerimaan; pilihan ini belum menandai pembayaran lunas.</p>
                        @endif
                        @if ($method->instructions)
                            <p class="muted">{{ $method->instructions }}</p>
                        @endif

                        <form method="POST" action="{{ route('customer.payments.submit', $reservation) }}" enctype="multipart/form-data" class="payment-submit-form">
                            @csrf
                            <input type="hidden" name="payment_method_id" value="{{ $method->id }}">
                            @if ($method->method_type !== 'cash')
                                <label>Referensi transfer (opsional)<input type="text" name="reference" maxlength="120" value="{{ $sameMethodProof ? $payment->reference : '' }}"></label>
                                <label>Bukti pembayaran (JPG, PNG, atau PDF; maks. 5 MB)
                                    <input type="file" name="proof" accept=".jpg,.jpeg,.png,.pdf" @required(! $sameMethodProof)>
                                </label>
                            @endif
                            <button class="button button-primary" type="submit">
                                {{ $method->method_type === 'cash' ? 'Pilih pembayaran tunai' : ($sameMethodProof ? 'Kirim atau ganti bukti' : 'Kirim bukti pembayaran') }}
                            </button>
                        </form>
                    </article>
                @endforeach
            </div>
        </section>
    @elseif ($canSubmit)
        <section class="dashboard-panel">
            <div class="dashboard-empty-state"><strong>Metode pembayaran belum tersedia</strong><span>Hubungi tenant untuk mendapatkan instruksi pembayaran.</span></div>
        </section>
    @endif

    @if ($payment->proof_path)
        <p><a class="table-action" href="{{ route('customer.payments.proof', $payment) }}">Lihat bukti pembayaran yang dikirim</a></p>
    @endif
    <a class="button button-secondary" href="{{ route('customer.reservations.show', $reservation) }}">Kembali ke reservasi</a>
@endsection
