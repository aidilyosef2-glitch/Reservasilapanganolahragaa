@extends('layouts.super-admin')

@section('title', 'Dashboard Super Admin')
@section('page-heading', 'Dashboard')

@section('content')
    @include('components.form-errors')

    <div class="dashboard-welcome">
        <div>
            <p class="eyebrow">Ringkasan platform</p>
            <h2>Selamat datang, {{ auth()->user()->name }}</h2>
            <p>Pantau operasional seluruh tenant dari satu tempat.</p>
        </div>
        <a class="button button-primary" href="#new-tenant-form">
            <x-super-admin.icon name="tenants" />
            <span>Tambah tenant</span>
        </a>
    </div>

    <section class="dashboard-filter-panel" aria-label="Filter dashboard">
        <div>
            <strong>Periode laporan</strong>
            <span>Filter memengaruhi grafik, tenant terbaru, dan aktivitas. Maksimal 24 bulan.</span>
        </div>
        <form method="GET" action="{{ route('super-admin.dashboard') }}" class="dashboard-filter-form">
            <label>
                Dari
                <input type="date" name="from" value="{{ $filters['from'] }}" required>
            </label>
            <label>
                Sampai
                <input type="date" name="to" value="{{ $filters['to'] }}" required>
            </label>
            <label class="filter-search">
                Cari tenant/aktivitas
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Nama tenant atau kata kunci">
            </label>
            <label>
                Status tenant
                <select name="status">
                    <option value="">Semua</option>
                    @foreach (['active' => 'Aktif', 'inactive' => 'Nonaktif', 'suspended' => 'Ditangguhkan'] as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button button-secondary" type="submit">Terapkan</button>
            <a class="filter-reset" href="{{ route('super-admin.dashboard') }}">Reset</a>
        </form>
    </section>

    <section class="stats-grid" aria-label="Statistik keseluruhan">
        <article class="dashboard-stat-card stat-blue">
            <span class="stat-icon"><x-super-admin.icon name="tenants" /></span>
            <span class="stat-label">Total Tenant</span>
            <strong>{{ number_format($statistics['tenants'], 0, ',', '.') }}</strong>
            <small>Seluruh tenant terdaftar</small>
        </article>
        <article class="dashboard-stat-card stat-green">
            <span class="stat-icon"><x-super-admin.icon name="tenants" /></span>
            <span class="stat-label">Tenant Aktif</span>
            <strong>{{ number_format($statistics['active_tenants'], 0, ',', '.') }}</strong>
            <small>Dapat menjalankan operasional</small>
        </article>
        <article class="dashboard-stat-card stat-amber">
            <span class="stat-icon"><x-super-admin.icon name="activity" /></span>
            <span class="stat-label">Tenant Nonaktif</span>
            <strong>{{ number_format($statistics['inactive_tenants'], 0, ',', '.') }}</strong>
            <small>Nonaktif atau ditangguhkan</small>
        </article>
        <article class="dashboard-stat-card stat-violet">
            <span class="stat-icon"><x-super-admin.icon name="users" /></span>
            <span class="stat-label">Total Pengguna</span>
            <strong>{{ number_format($statistics['users'], 0, ',', '.') }}</strong>
            <small>Semua role dalam sistem</small>
        </article>
        <article class="dashboard-stat-card stat-cyan">
            <span class="stat-icon"><x-super-admin.icon name="fields" /></span>
            <span class="stat-label">Total Lapangan</span>
            <strong>{{ number_format($statistics['fields'], 0, ',', '.') }}</strong>
            <small>Seluruh tenant</small>
        </article>
        <article class="dashboard-stat-card stat-blue">
            <span class="stat-icon"><x-super-admin.icon name="calendar" /></span>
            <span class="stat-label">Total Reservasi</span>
            <strong>{{ number_format($statistics['reservations'], 0, ',', '.') }}</strong>
            <small>Sepanjang waktu</small>
        </article>
        <article class="dashboard-stat-card stat-amber">
            <span class="stat-icon"><x-super-admin.icon name="calendar" /></span>
            <span class="stat-label">Menunggu Konfirmasi</span>
            <strong>{{ number_format($statistics['pending_reservations'], 0, ',', '.') }}</strong>
            <small>Menunggu pembayaran/konfirmasi</small>
        </article>
        <article class="dashboard-stat-card stat-green">
            <span class="stat-icon"><x-super-admin.icon name="activity" /></span>
            <span class="stat-label">Reservasi Selesai</span>
            <strong>{{ number_format($statistics['completed_reservations'], 0, ',', '.') }}</strong>
            <small>Status selesai</small>
        </article>
        <article class="dashboard-stat-card stat-violet">
            <span class="stat-icon"><x-super-admin.icon name="payments" /></span>
            <span class="stat-label">Pembayaran Terverifikasi</span>
            <strong>{{ number_format($statistics['verified_payments'], 0, ',', '.') }}</strong>
            <small>Tidak termasuk reservasi batal</small>
        </article>
        <article class="dashboard-stat-card stat-revenue">
            <span class="stat-icon"><x-super-admin.icon name="reports" /></span>
            <span class="stat-label">Total Pendapatan</span>
            <strong>Rp {{ number_format($statistics['revenue'], 0, ',', '.') }}</strong>
            <small>Hanya pembayaran terverifikasi</small>
        </article>
    </section>

    <section class="chart-grid" aria-label="Grafik statistik periode terpilih">
        <article class="dashboard-panel chart-panel">
            <div class="dashboard-panel-heading">
                <div><h2>Jumlah Reservasi</h2><p>Reservasi berdasarkan tanggal mulai</p></div>
                <span class="chart-period">{{ $filters['from'] }} – {{ $filters['to'] }}</span>
            </div>
            @if ($charts['reservations']['has_data'])
                <div class="chart-canvas-wrap"><canvas id="reservations-chart" aria-label="Grafik jumlah reservasi berdasarkan bulan"></canvas></div>
            @else
                <div class="chart-empty">Belum ada data reservasi pada periode ini.</div>
            @endif
        </article>

        <article class="dashboard-panel chart-panel">
            <div class="dashboard-panel-heading">
                <div><h2>Pendapatan Bulanan</h2><p>Pembayaran valid dan terverifikasi</p></div>
                <span class="chart-period">Rupiah</span>
            </div>
            @if ($charts['revenue']['has_data'])
                <div class="chart-canvas-wrap"><canvas id="revenue-chart" aria-label="Grafik pendapatan berdasarkan bulan"></canvas></div>
            @else
                <div class="chart-empty">Belum ada pembayaran terverifikasi pada periode ini.</div>
            @endif
        </article>

        <article class="dashboard-panel chart-panel">
            <div class="dashboard-panel-heading">
                <div><h2>Status Reservasi</h2><p>Distribusi reservasi pada periode terpilih</p></div>
            </div>
            @if ($charts['reservation_status']['has_data'])
                <div class="chart-canvas-wrap chart-doughnut-wrap"><canvas id="reservation-status-chart" aria-label="Grafik status reservasi"></canvas></div>
            @else
                <div class="chart-empty">Belum ada data status reservasi.</div>
            @endif
        </article>

        <article class="dashboard-panel chart-panel">
            <div class="dashboard-panel-heading">
                <div><h2>Pertumbuhan Tenant</h2><p>Tenant baru berdasarkan tanggal pendaftaran</p></div>
            </div>
            @if ($charts['tenant_growth']['has_data'])
                <div class="chart-canvas-wrap"><canvas id="tenant-growth-chart" aria-label="Grafik pertumbuhan tenant"></canvas></div>
            @else
                <div class="chart-empty">Belum ada tenant baru pada periode ini.</div>
            @endif
        </article>
    </section>

    <script type="application/json" id="dashboard-chart-data">{!! json_encode($charts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading">
            <div><h2>Tenant Terbaru</h2><p>Tenant terdaftar pada periode yang dipilih</p></div>
            <a class="panel-link" href="{{ route('super-admin.tenants.index', request()->query()) }}">Manajemen tenant <span aria-hidden="true">→</span></a>
        </div>
        @if ($tenants->isEmpty())
            <div class="dashboard-empty-state">
                <x-super-admin.icon name="tenants" />
                <strong>Belum ada tenant pada periode ini</strong>
                <span>Sesuaikan filter atau tambahkan tenant baru.</span>
            </div>
        @else
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead>
                    <tr><th>Nama tenant</th><th>Email</th><th>Nomor telepon</th><th>Tanggal daftar</th><th>Status</th><th>Aksi</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($tenants as $tenant)
                        <tr>
                            <td><strong>{{ $tenant->name }}</strong><small>{{ $tenant->slug }}</small></td>
                            <td>{{ $tenant->email ?? '—' }}</td>
                            <td>{{ $tenant->phone ?? '—' }}</td>
                            <td>{{ $tenant->created_at->format('d M Y') }}</td>
                            <td><span class="status-badge status-{{ $tenant->status }}">{{ str_replace('_', ' ', $tenant->status) }}</span></td>
                            <td><a class="table-action" href="{{ route('super-admin.tenants.show', $tenant) }}">Detail</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $tenants->links() }}</div>
        @endif
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading">
            <div><h2>Aktivitas Terbaru</h2><p>Perubahan sistem yang tercatat pada periode terpilih</p></div>
            <a class="panel-link" href="{{ route('super-admin.activity', request()->query()) }}">Lihat semua <span aria-hidden="true">→</span></a>
        </div>
        @if ($activity->isEmpty())
            <div class="dashboard-empty-state">
                <x-super-admin.icon name="activity" />
                <strong>Belum ada aktivitas pada periode ini</strong>
                <span>Aktivitas sistem akan muncul setelah ada tindakan yang tercatat.</span>
            </div>
        @else
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead>
                    <tr><th>Tenant</th><th>Aktivitas</th><th>Pengguna</th><th>Tanggal</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($activity as $item)
                        <tr>
                            <td>{{ $item->tenant?->name ?? 'Platform' }}</td>
                            <td><strong>{{ str_replace('.', ' ', $item->action) }}</strong></td>
                            <td>{{ $item->user?->name ?? 'Sistem' }}</td>
                            <td>{{ $item->created_at->format('d M Y H:i') }}</td>
                            <td><span class="status-badge status-active">Berhasil</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $activity->links() }}</div>
        @endif
    </section>

    <section class="dashboard-panel" id="new-tenant-form">
        <div class="dashboard-panel-heading">
            <div><h2>Tambahkan tenant</h2><p>Tenant baru langsung berstatus aktif. Admin dapat ditambahkan dari halaman detail tenant.</p></div>
        </div>
        <form method="POST" action="{{ route('super-admin.tenants.store') }}" class="dashboard-form-grid">
            @csrf
            <label>Nama tempat olahraga <input name="name" value="{{ old('name') }}" required maxlength="150"></label>
            <label>Slug tenant <input name="slug" value="{{ old('slug') }}" placeholder="arena-olahraga" required maxlength="150"></label>
            <label>Email tenant <input type="email" name="email" value="{{ old('email') }}" maxlength="150"></label>
            <label>Nomor telepon <input name="phone" value="{{ old('phone') }}" maxlength="30"></label>
            <label class="form-wide">Alamat <textarea name="address" rows="3" maxlength="2000">{{ old('address') }}</textarea></label>
            <label>URL logo <input type="url" name="logo_url" value="{{ old('logo_url') }}" maxlength="255"></label>
            <div class="dashboard-form-action"><button class="button button-primary" type="submit">Buat tenant</button></div>
        </form>
    </section>
@endsection
