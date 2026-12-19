@extends('layouts.tenant-admin')

@section('title', 'Verifikasi Pembayaran')
@section('page-heading', 'Verifikasi Pembayaran')

@section('content')
    @include('components.form-errors')

    @php
        $statusLabels = [
            'unpaid' => 'Belum dibayar',
            'waiting_verification' => 'Menunggu verifikasi',
            'cash_due' => 'Menunggu pembayaran tunai',
            'paid' => 'Berhasil',
            'verified' => 'Terverifikasi',
            'rejected' => 'Ditolak',
            'expired' => 'Kedaluwarsa',
        ];
    @endphp

    <div class="dashboard-welcome compact-welcome">
        <div><p class="eyebrow">Operasional {{ $tenant->name }}</p><h2>Verifikasi transaksi</h2><p>Ringkasan dan transaksi hanya mencakup tenant ini.</p></div>
        <a class="button button-secondary" href="{{ route('tenant.payments.methods') }}">Atur metode pembayaran</a>
    </div>

    <section class="stats-grid" aria-label="Ringkasan pembayaran">
        <article class="dashboard-stat-card stat-revenue">
            <span class="stat-label">Total pembayaran masuk</span>
            <strong>Rp {{ number_format($summary['total_received'], 0, ',', '.') }}</strong>
            <span class="stat-description">Pembayaran yang sudah berhasil</span>
        </article>
        <article class="dashboard-stat-card stat-amber">
            <span class="stat-label">Menunggu verifikasi</span>
            <strong>{{ number_format($summary['waiting_verification'], 0, ',', '.') }}</strong>
            <span class="stat-description">Bukti pembayaran yang perlu diperiksa</span>
        </article>
        <article class="dashboard-stat-card stat-green">
            <span class="stat-label">Pembayaran berhasil</span>
            <strong>{{ number_format($summary['paid'], 0, ',', '.') }}</strong>
        </article>
        <article class="dashboard-stat-card stat-violet">
            <span class="stat-label">Pembayaran ditolak</span>
            <strong>{{ number_format($summary['rejected'], 0, ',', '.') }}</strong>
        </article>
        <article class="dashboard-stat-card stat-blue">
            <span class="stat-label">Pembayaran kedaluwarsa</span>
            <strong>{{ number_format($summary['expired'], 0, ',', '.') }}</strong>
        </article>
    </section>

    <section class="dashboard-filter-panel">
        <form method="GET" action="{{ route('tenant.payments.index') }}" class="dashboard-filter-form">
            <label>Dari tanggal<input type="date" name="from" value="{{ $filters['from'] }}"></label>
            <label>Sampai tanggal<input type="date" name="to" value="{{ $filters['to'] }}"></label>
            <label>Status
                <select name="status">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $statusLabels[$status] ?? str_replace('_', ' ', ucfirst($status)) }}</option>
                    @endforeach
                </select>
            </label>
            <label>Metode pembayaran
                <select name="payment_method_id">
                    <option value="">Semua metode</option>
                    @foreach ($paymentMethods as $method)
                        <option value="{{ $method->id }}" @selected((string) $filters['payment_method_id'] === (string) $method->id)>{{ $method->display_name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Nama pelanggan<input type="search" name="customer" value="{{ $filters['customer'] }}" maxlength="120"></label>
            <label>Lapangan
                <select name="field_id">
                    <option value="">Semua lapangan</option>
                    @foreach ($fields as $field)
                        <option value="{{ $field->id }}" @selected((string) $filters['field_id'] === (string) $field->id)>{{ $field->name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button button-secondary" type="submit">Terapkan filter</button>
            <a class="filter-reset" href="{{ route('tenant.payments.index') }}">Reset</a>
        </form>
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading">
            <div><h2>Daftar transaksi</h2><p>{{ number_format($payments->total(), 0, ',', '.') }} transaksi ditemukan</p></div>
        </div>
        @if ($payments->isEmpty())
            <div class="dashboard-empty-state"><strong>Tidak ada transaksi pada filter ini</strong><span>Ubah filter atau periksa transaksi tenant Anda.</span></div>
        @else
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead><tr><th>Kode transaksi</th><th>Kode reservasi</th><th>Pelanggan</th><th>Lapangan</th><th>Tanggal pembayaran</th><th>Metode</th><th>Nominal</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                    @foreach ($payments as $payment)
                        @php
                            $detail = $payment->reservation?->details->first();
                            $date = $payment->paid_at ?? $payment->updated_at ?? $payment->created_at;
                            $statusClass = in_array($payment->status, ['paid', 'verified'], true)
                                ? 'status-success'
                                : (in_array($payment->status, ['waiting_verification', 'cash_due'], true)
                                    ? 'status-pending'
                                    : ($payment->status === 'rejected' ? 'status-danger' : 'status-neutral'));
                        @endphp
                        <tr>
                            <td><strong>{{ $payment->transaction_code ?? 'Transaksi lama' }}</strong></td>
                            <td>{{ $payment->reservation?->reservation_code ?? '—' }}</td>
                            <td>{{ $payment->customer?->name ?? '—' }}</td>
                            <td>{{ $detail?->field?->name ?? '—' }}</td>
                            <td>{{ $date?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}</td>
                            <td>{{ $payment->paymentMethod?->display_name ?? ucfirst($payment->payment_method) }}</td>
                            <td>Rp {{ number_format((float) ($payment->amount_paid ?? $payment->amount), 0, ',', '.') }}</td>
                            <td><span class="status-badge {{ $statusClass }}">{{ $statusLabels[$payment->status] ?? str_replace('_', ' ', ucfirst($payment->status)) }}</span></td>
                            <td><a class="table-action" href="{{ route('tenant.payments.show', $payment) }}">Detail</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $payments->links() }}</div>
        @endif
    </section>
@endsection
