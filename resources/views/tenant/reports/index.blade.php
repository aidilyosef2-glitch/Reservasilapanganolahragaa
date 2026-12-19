@extends('layouts.tenant-admin')

@section('title', 'Laporan Transaksi dan Keuangan')
@section('page-heading', 'Laporan')

@section('content')
    @include('components.form-errors')

    @php
        $periodLabels = [
            'day' => 'Harian',
            'week' => 'Mingguan',
            'month' => 'Bulanan',
            'year' => 'Tahunan',
            'custom' => 'Rentang khusus',
        ];
        $reservationStatusLabels = [
            'pending_payment' => 'Menunggu pembayaran',
            'pending_confirmation' => 'Menunggu verifikasi',
            'confirmed' => 'Dikonfirmasi',
            'rejected' => 'Ditolak',
            'cancelled' => 'Dibatalkan',
            'completed' => 'Selesai',
            'expired' => 'Kedaluwarsa',
        ];
        $paymentStatusLabels = [
            'paid' => 'Lunas',
            'verified' => 'Terverifikasi',
        ];
    @endphp

    <div class="dashboard-welcome compact-welcome">
        <div>
            <p class="eyebrow">Keuangan {{ $tenant->name }}</p>
            <h2>Laporan transaksi dan reservasi</h2>
            <p>Data laporan dibatasi pada tenant ini dan dihitung dari transaksi tersimpan.</p>
        </div>
    </div>

    <section class="dashboard-filter-panel" aria-label="Filter laporan">
        <form method="GET" action="{{ route('tenant.reports.index') }}" class="dashboard-filter-form">
            <label>Periode grafik
                <select name="period">
                    @foreach ($periods as $period)
                        <option value="{{ $period }}" @selected($filters['period'] === $period)>{{ $periodLabels[$period] }}</option>
                    @endforeach
                </select>
            </label>
            <label>Dari tanggal<input type="date" name="from" value="{{ $filters['from'] }}"></label>
            <label>Sampai tanggal<input type="date" name="to" value="{{ $filters['to'] }}"></label>
            <label>Status reservasi
                <select name="status">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $reservationStatusLabels[$status] }}</option>
                    @endforeach
                </select>
            </label>
            <label>Lapangan
                <select name="field_id">
                    <option value="">Semua lapangan</option>
                    @foreach ($fields as $field)
                        <option value="{{ $field->id }}" @selected((string) $filters['field_id'] === (string) $field->id)>{{ $field->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="filter-search">Cari reservasi
                <input type="search" name="q" value="{{ $filters['q'] }}" maxlength="150" placeholder="Kode, pelanggan, lapangan">
            </label>
            <button class="button button-secondary" type="submit">Terapkan filter</button>
            <a class="filter-reset" href="{{ route('tenant.reports.index') }}">Reset</a>
        </form>
        <p class="muted">Rentang laporan: {{ $filters['from'] }} – {{ $filters['to'] }} · Waktu transaksi mengikuti zona {{ config('app.timezone') }}.</p>
    </section>

    <section class="stats-grid" aria-label="Ringkasan keuangan dan reservasi">
        <article class="dashboard-stat-card stat-revenue">
            <span class="stat-label">Total pendapatan</span>
            <strong>Rp {{ number_format($summary['revenue'], 0, ',', '.') }}</strong>
            <small>Transaksi lunas dan valid pada rentang ini</small>
        </article>
        <article class="dashboard-stat-card stat-blue">
            <span class="stat-label">Transaksi berhasil</span>
            <strong>{{ number_format($summary['successful_transactions'], 0, ',', '.') }}</strong>
            <small>Pembayaran yang sudah diterima</small>
        </article>
        <article class="dashboard-stat-card stat-violet">
            <span class="stat-label">Total reservasi</span>
            <strong>{{ number_format($summary['reservations'], 0, ',', '.') }}</strong>
            <small>Berdasarkan tanggal bermain</small>
        </article>
        <article class="dashboard-stat-card stat-green">
            <span class="stat-label">Reservasi selesai</span>
            <strong>{{ number_format($summary['completed_reservations'], 0, ',', '.') }}</strong>
        </article>
        <article class="dashboard-stat-card stat-amber">
            <span class="stat-label">Reservasi dibatalkan</span>
            <strong>{{ number_format($summary['cancelled_reservations'], 0, ',', '.') }}</strong>
        </article>
        <article class="dashboard-stat-card stat-cyan">
            <span class="stat-label">Menunggu verifikasi</span>
            <strong>{{ number_format($summary['waiting_verification'], 0, ',', '.') }}</strong>
        </article>
        <article class="dashboard-stat-card stat-violet">
            <span class="stat-label">Pembayaran ditolak</span>
            <strong>{{ number_format($summary['rejected_payments'], 0, ',', '.') }}</strong>
        </article>
    </section>

    <section class="dashboard-panel chart-panel">
        <div class="dashboard-panel-heading">
            <div><h2>Grafik pendapatan {{ strtolower($periodLabels[$filters['period']]) }}</h2><p>Hanya pembayaran berhasil yang tercatat sebagai pendapatan.</p></div>
            <span class="chart-period">Rp · {{ $filters['from'] }} – {{ $filters['to'] }}</span>
        </div>
        @if ($revenueChart['has_data'])
            <div class="chart-canvas-wrap"><canvas id="revenue-chart" aria-label="Grafik pendapatan {{ strtolower($periodLabels[$filters['period']]) }}"></canvas></div>
        @else
            <div class="chart-empty">Belum ada pendapatan pada rentang ini.</div>
        @endif
    </section>
    <script type="application/json" id="dashboard-chart-data">{!! json_encode(['revenue' => $revenueChart], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading">
            <div><h2>Laporan pendapatan</h2><p>{{ number_format($revenuePayments->total(), 0, ',', '.') }} transaksi berhasil · transaksi pending, ditolak, kedaluwarsa, dan reservasi batal tidak dihitung.</p></div>
        </div>
        @if ($revenuePayments->isEmpty())
            <div class="dashboard-empty-state"><strong>Belum ada pendapatan pada periode ini</strong><span>Transaksi hanya ditampilkan setelah pembayaran diterima dan tervalidasi.</span></div>
        @else
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead>
                    <tr><th>Tanggal transaksi</th><th>Kode transaksi</th><th>Kode reservasi</th><th>Pelanggan</th><th>Lapangan</th><th>Metode</th><th>Nominal</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($revenuePayments as $payment)
                        @php
                            $detail = $payment->reservation?->details->first();
                            $paidAt = $payment->paid_at ?? $payment->verified_at;
                        @endphp
                        <tr>
                            <td>{{ $paidAt?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}</td>
                            <td><strong>{{ $payment->transaction_code ?? '—' }}</strong></td>
                            <td>{{ $payment->reservation?->reservation_code ?? '—' }}</td>
                            <td>{{ $payment->customer?->name ?? '—' }}</td>
                            <td>{{ $detail?->field?->name ?? '—' }}</td>
                            <td>{{ $payment->method_snapshot['display_name'] ?? $payment->paymentMethod?->display_name ?? ucfirst($payment->payment_method) }}</td>
                            <td>Rp {{ number_format((float) ($payment->amount_paid ?? $payment->amount), 0, ',', '.') }}</td>
                            <td><span class="status-badge status-success">{{ $paymentStatusLabels[$payment->status] ?? 'Berhasil' }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $revenuePayments->links() }}</div>
        @endif
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading">
            <div><h2>Laporan reservasi</h2><p>{{ number_format($reservations->total(), 0, ',', '.') }} reservasi sesuai rentang dan filter.</p></div>
        </div>
        @if ($reservations->isEmpty())
            <div class="dashboard-empty-state"><strong>Tidak ada reservasi pada filter ini</strong><span>Ubah rentang, lapangan, status, atau pencarian.</span></div>
        @else
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead>
                    <tr><th>Kode reservasi</th><th>Pelanggan</th><th>Tenant</th><th>Lapangan</th><th>Olahraga</th><th>Tanggal bermain</th><th>Jam</th><th>Durasi</th><th>Total harga</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($reservations as $reservation)
                        @php($detail = $reservation->details->first())
                        <tr>
                            <td><a class="table-action" href="{{ route('tenant.reservations.show', $reservation) }}">{{ $reservation->reservation_code }}</a></td>
                            <td>{{ $reservation->customer?->name ?? '—' }}</td>
                            <td>{{ $tenant->name }}</td>
                            <td>{{ $detail?->field?->name ?? '—' }}</td>
                            <td>{{ $detail?->field?->sport?->name ?? '—' }}</td>
                            <td>{{ $reservation->start_datetime->timezone(config('app.timezone'))->format('d M Y') }}</td>
                            <td>{{ $reservation->start_datetime->timezone(config('app.timezone'))->format('H:i') }}–{{ $reservation->end_datetime->timezone(config('app.timezone'))->format('H:i') }}</td>
                            <td>{{ $detail?->duration_minutes ?? $reservation->start_datetime->diffInMinutes($reservation->end_datetime) }} menit</td>
                            <td>Rp {{ number_format((float) $reservation->total_amount, 0, ',', '.') }}</td>
                            <td><span class="status-badge {{ in_array($reservation->status, ['confirmed', 'completed'], true) ? 'status-success' : (str_starts_with($reservation->status, 'pending') ? 'status-pending' : ($reservation->status === 'rejected' ? 'status-danger' : 'status-neutral')) }}">{{ $reservationStatusLabels[$reservation->status] ?? str_replace('_', ' ', ucfirst($reservation->status)) }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $reservations->links() }}</div>
        @endif
    </section>
@endsection
