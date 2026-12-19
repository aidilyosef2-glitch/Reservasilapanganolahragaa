@extends('layouts.tenant-admin')

@section('title', 'Dashboard Admin Tenant')
@section('page-heading', 'Dashboard')

@section('content')
    @include('components.form-errors')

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

    <div class="dashboard-welcome tenant-dashboard-welcome">
        <div>
            <p class="eyebrow">Ringkasan operasional</p>
            <h2>Selamat datang, {{ auth()->user()->name }}</h2>
            <p>Pantau reservasi dan aktivitas {{ $tenant->name }}.</p>
        </div>
        <a class="button button-primary" href="#recent-reservations">
            <x-super-admin.icon name="calendar" />
            <span>{{ number_format($newReservationCount, 0, ',', '.') }} reservasi baru hari ini</span>
        </a>
    </div>

    <section class="dashboard-filter-panel" aria-label="Filter dashboard">
        <div>
            <strong>Periode reservasi</strong>
            <span>Filter memengaruhi grafik dan daftar reservasi.</span>
        </div>
        <form method="GET" action="{{ route('tenant.dashboard') }}" class="dashboard-filter-form">
            <label>
                Dari
                <input type="date" name="from" value="{{ $filters['from'] }}" required>
            </label>
            <label>
                Sampai
                <input type="date" name="to" value="{{ $filters['to'] }}" required>
            </label>
            <label class="filter-search">
                Cari reservasi
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Kode, pelanggan, lapangan">
            </label>
            <label>
                Status
                <select name="status">
                    <option value="">Semua status</option>
                    @foreach ($statusLabels as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button button-secondary" type="submit">Terapkan</button>
            <a class="filter-reset" href="{{ route('tenant.dashboard') }}">Reset</a>
        </form>
    </section>

    <section class="stats-grid" aria-label="Statistik tenant">
        <article class="dashboard-stat-card stat-cyan">
            <span class="stat-icon"><x-super-admin.icon name="fields" /></span>
            <span class="stat-label">Total Lapangan</span>
            <strong>{{ number_format($statistics['fields'], 0, ',', '.') }}</strong>
            <small>Lapangan milik tenant ini</small>
        </article>
        <article class="dashboard-stat-card stat-blue">
            <span class="stat-icon"><x-super-admin.icon name="calendar" /></span>
            <span class="stat-label">Total Reservasi</span>
            <strong>{{ number_format($statistics['reservations'], 0, ',', '.') }}</strong>
            <small>Sepanjang waktu</small>
        </article>
        <article class="dashboard-stat-card stat-violet">
            <span class="stat-icon"><x-super-admin.icon name="calendar" /></span>
            <span class="stat-label">Reservasi Hari Ini</span>
            <strong>{{ number_format($statistics['today_reservations'], 0, ',', '.') }}</strong>
            <small>Sesuai zona waktu aplikasi</small>
        </article>
        <article class="dashboard-stat-card stat-amber">
            <span class="stat-icon"><x-super-admin.icon name="activity" /></span>
            <span class="stat-label">Menunggu Konfirmasi</span>
            <strong>{{ number_format($statistics['pending_reservations'], 0, ',', '.') }}</strong>
            <small>Perlu ditindaklanjuti</small>
        </article>
        <article class="dashboard-stat-card stat-green">
            <span class="stat-icon"><x-super-admin.icon name="activity" /></span>
            <span class="stat-label">Dikonfirmasi</span>
            <strong>{{ number_format($statistics['confirmed_reservations'], 0, ',', '.') }}</strong>
            <small>Status reservasi confirmed</small>
        </article>
        <article class="dashboard-stat-card stat-green">
            <span class="stat-icon"><x-super-admin.icon name="reports" /></span>
            <span class="stat-label">Reservasi Selesai</span>
            <strong>{{ number_format($statistics['completed_reservations'], 0, ',', '.') }}</strong>
            <small>Sepanjang waktu</small>
        </article>
        <article class="dashboard-stat-card stat-amber">
            <span class="stat-icon"><x-super-admin.icon name="calendar" /></span>
            <span class="stat-label">Reservasi Dibatalkan</span>
            <strong>{{ number_format($statistics['cancelled_reservations'], 0, ',', '.') }}</strong>
            <small>Tidak termasuk penolakan/kedaluwarsa</small>
        </article>
        <article class="dashboard-stat-card stat-violet">
            <span class="stat-icon"><x-super-admin.icon name="users" /></span>
            <span class="stat-label">Total Pelanggan</span>
            <strong>{{ number_format($statistics['customers'], 0, ',', '.') }}</strong>
            <small>Pelanggan unik yang pernah reservasi</small>
        </article>
        <article class="dashboard-stat-card stat-blue">
            <span class="stat-icon"><x-super-admin.icon name="payments" /></span>
            <span class="stat-label">Pembayaran Terverifikasi</span>
            <strong>{{ number_format($statistics['verified_payments'], 0, ',', '.') }}</strong>
            <small>Reservasi valid milik tenant ini</small>
        </article>
        <article class="dashboard-stat-card stat-revenue">
            <span class="stat-icon"><x-super-admin.icon name="reports" /></span>
            <span class="stat-label">Total Pendapatan</span>
            <strong>Rp {{ number_format($statistics['revenue'], 0, ',', '.') }}</strong>
            <small>Hanya pembayaran terverifikasi</small>
        </article>
    </section>

    <section class="chart-grid" aria-label="Grafik statistik tenant">
        <article class="dashboard-panel chart-panel">
            <div class="dashboard-panel-heading">
                <div><h2>Reservasi Bulanan</h2><p>Berdasarkan waktu mulai reservasi</p></div>
                <span class="chart-period">{{ $filters['from'] }} – {{ $filters['to'] }}</span>
            </div>
            @if ($charts['reservations']['has_data'])
                <div class="chart-canvas-wrap"><canvas id="reservations-chart" aria-label="Grafik reservasi bulanan"></canvas></div>
            @else
                <div class="chart-empty">Belum ada reservasi pada periode ini.</div>
            @endif
        </article>
        <article class="dashboard-panel chart-panel">
            <div class="dashboard-panel-heading">
                <div><h2>Pendapatan Bulanan</h2><p>Pembayaran valid dan terverifikasi</p></div>
                <span class="chart-period">Rupiah</span>
            </div>
            @if ($charts['revenue']['has_data'])
                <div class="chart-canvas-wrap"><canvas id="revenue-chart" aria-label="Grafik pendapatan bulanan"></canvas></div>
            @else
                <div class="chart-empty">Belum ada pembayaran terverifikasi pada periode ini.</div>
            @endif
        </article>
        <article class="dashboard-panel chart-panel">
            <div class="dashboard-panel-heading">
                <div><h2>Status Reservasi</h2><p>Distribusi status pada periode terpilih</p></div>
            </div>
            @if ($charts['reservation_status']['has_data'])
                <div class="chart-canvas-wrap chart-doughnut-wrap"><canvas id="reservation-status-chart" aria-label="Grafik status reservasi"></canvas></div>
            @else
                <div class="chart-empty">Belum ada data status reservasi.</div>
            @endif
        </article>
        <article class="dashboard-panel chart-panel">
            <div class="dashboard-panel-heading">
                <div><h2>Lapangan Paling Sering Dipesan</h2><p>Jumlah item reservasi pada periode terpilih</p></div>
            </div>
            @if ($charts['popular_fields']['has_data'])
                <div class="chart-canvas-wrap"><canvas id="popular-fields-chart" aria-label="Grafik lapangan paling sering dipesan"></canvas></div>
            @else
                <div class="chart-empty">Belum ada pemesanan lapangan pada periode ini.</div>
            @endif
        </article>
    </section>

    <script type="application/json" id="dashboard-chart-data">{!! json_encode($charts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>

    <section class="dashboard-panel tenant-profile-summary">
        <div class="dashboard-panel-heading">
            <div><h2>Profil Tempat Olahraga</h2><p>Informasi tenant yang sedang Anda kelola</p></div>
            <a class="panel-link" href="{{ route('tenant.profile.edit') }}">Ubah profil <span aria-hidden="true">→</span></a>
        </div>
        <div class="tenant-profile-content">
            <div class="tenant-profile-logo">
                @if ($tenant->logo_url)
                    <img src="{{ $tenant->logo_url }}" alt="Logo {{ $tenant->name }}" loading="lazy" referrerpolicy="no-referrer">
                @else
                    <span>{{ mb_substr($tenant->name, 0, 1) }}</span>
                @endif
            </div>
            <div class="tenant-profile-details">
                <div><span>Nama</span><strong>{{ $tenant->name }}</strong></div>
                <div><span>Alamat</span><strong>{{ $tenant->address ?: 'Belum diisi' }}</strong></div>
                <div><span>Telepon</span><strong>{{ $tenant->phone ?: 'Belum diisi' }}</strong></div>
                <div><span>Email</span><strong>{{ $tenant->email ?: 'Belum diisi' }}</strong></div>
                <div><span>Status</span><strong><span class="status-badge status-{{ $tenant->status }}">{{ $tenant->status }}</span></strong></div>
            </div>
        </div>
    </section>

    <section class="dashboard-panel" id="recent-reservations">
        <div class="dashboard-panel-heading">
            <div><h2>Reservasi Terbaru</h2><p>{{ $reservations->total() }} reservasi sesuai filter periode</p></div>
            <a class="panel-link" href="{{ route('tenant.reservations.index') }}">Daftar lengkap <span aria-hidden="true">→</span></a>
        </div>
        @if ($reservations->isEmpty())
            <div class="dashboard-empty-state">
                <x-super-admin.icon name="calendar" />
                <strong>Belum ada reservasi pada filter ini</strong>
                <span>Ubah periode, status, atau kata kunci pencarian.</span>
            </div>
        @else
            <div class="dashboard-table-wrap">
                <table class="dashboard-table tenant-reservations-table">
                    <thead>
                    <tr><th>Kode</th><th>Pelanggan</th><th>Lapangan</th><th>Tanggal</th><th>Jam</th><th>Total</th><th>Status</th><th>Pembayaran</th><th>Aksi</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($reservations as $reservation)
                        @php
                            $reservationStatusClass = in_array($reservation->status, ['confirmed', 'completed'], true)
                                ? 'status-success'
                                : (str_starts_with($reservation->status, 'pending') ? 'status-pending' : (in_array($reservation->status, ['cancelled', 'canceled', 'cancelled_by_customer', 'cancelled_by_admin', 'rejected', 'expired'], true) ? 'status-danger' : 'status-neutral'));
                            $payment = $reservation->payments->sortByDesc('created_at')->first();
                            $paymentStatusClass = $payment?->status === 'verified'
                                ? 'status-success'
                                : ($payment?->status === 'pending' ? 'status-pending' : ($payment?->status === 'rejected' ? 'status-danger' : 'status-neutral'));
                        @endphp
                        <tr>
                            <td><strong>{{ $reservation->reservation_code }}</strong></td>
                            <td>{{ $reservation->customer?->name ?? 'Pelanggan tidak tersedia' }}</td>
                            <td>{{ $reservation->details->map(fn ($detail) => $detail->field?->name)->filter()->unique()->implode(', ') ?: '—' }}</td>
                            <td>{{ $reservation->start_datetime->timezone(config('app.timezone'))->format('d M Y') }}</td>
                            <td>{{ $reservation->start_datetime->timezone(config('app.timezone'))->format('H:i') }}–{{ $reservation->end_datetime->timezone(config('app.timezone'))->format('H:i') }}</td>
                            <td>Rp {{ number_format((float) $reservation->total_amount, 0, ',', '.') }}</td>
                            <td><span class="status-badge {{ $reservationStatusClass }}">{{ $statusLabels[$reservation->status] ?? $reservation->status }}</span></td>
                            <td><span class="status-badge {{ $paymentStatusClass }}">{{ $payment?->status ?? 'Belum dibayar' }}</span></td>
                            <td><a class="table-action" href="{{ route('tenant.reservations.show', $reservation) }}">Detail</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $reservations->links() }}</div>
        @endif
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading">
            <div><h2>Jadwal Reservasi Hari Ini</h2><p>{{ now(config('app.timezone'))->translatedFormat('l, d F Y') }} · zona waktu {{ config('app.timezone') }}</p></div>
            <span class="status-badge status-active">{{ $todaySchedule->count() }} jadwal</span>
        </div>
        @if ($todaySchedule->isEmpty())
            <div class="dashboard-empty-state">
                <x-super-admin.icon name="calendar" />
                <strong>Tidak ada jadwal reservasi hari ini</strong>
                <span>Jadwal baru akan tampil ketika ada reservasi aktif.</span>
            </div>
        @else
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead><tr><th>Lapangan</th><th>Pelanggan</th><th>Jam mulai</th><th>Jam selesai</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach ($todaySchedule as $schedule)
                        @php
                            $scheduleStatusClass = in_array($schedule->reservation?->status, ['confirmed', 'completed'], true)
                                ? 'status-success'
                                : (str_starts_with($schedule->reservation?->status ?? '', 'pending') ? 'status-pending' : 'status-neutral');
                        @endphp
                        <tr>
                            <td><strong>{{ $schedule->field?->name ?? 'Lapangan tidak tersedia' }}</strong></td>
                            <td>{{ $schedule->reservation?->customer?->name ?? 'Pelanggan tidak tersedia' }}</td>
                            <td>{{ $schedule->start_datetime->timezone(config('app.timezone'))->format('H:i') }}</td>
                            <td>{{ $schedule->end_datetime->timezone(config('app.timezone'))->format('H:i') }}</td>
                            <td><span class="status-badge {{ $scheduleStatusClass }}">{{ $statusLabels[$schedule->reservation?->status ?? ''] ?? $schedule->reservation?->status ?? 'Tidak diketahui' }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
