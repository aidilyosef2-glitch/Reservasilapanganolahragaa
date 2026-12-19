@extends('layouts.tenant-admin')

@section('title', 'Data Reservasi')
@section('page-heading', 'Data Reservasi')

@section('content')
    @include('components.form-errors')

    <div class="dashboard-welcome compact-welcome">
        <div><p class="eyebrow">Operasional tenant</p><h2>Reservasi pelanggan</h2><p>Daftar hanya memuat reservasi milik {{ $tenant->name }}.</p></div>
    </div>

    <section class="dashboard-filter-panel">
        <form method="GET" action="{{ route('tenant.reservations.index') }}" class="dashboard-filter-form">
            <label class="filter-search">Cari kode/pelanggan/lapangan<input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Kata kunci"></label>
            <label>Dari<input type="date" name="from" value="{{ $filters['from'] }}" required></label>
            <label>Sampai<input type="date" name="to" value="{{ $filters['to'] }}" required></label>
            <label>Lapangan
                <select name="field_id">
                    <option value="">Semua lapangan</option>
                    @foreach ($fields as $field)
                        <option value="{{ $field->id }}" @selected((string) $filters['field_id'] === (string) $field->id)>{{ $field->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Status
                <select name="status">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button button-secondary" type="submit">Terapkan filter</button>
            <a class="filter-reset" href="{{ route('tenant.reservations.index') }}">Reset</a>
        </form>
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Reservasi</h2><p>{{ number_format($reservations->total(), 0, ',', '.') }} data ditemukan</p></div></div>
        @if ($reservations->isEmpty())
            <div class="dashboard-empty-state"><strong>Tidak ada reservasi pada filter ini</strong><span>Ubah tanggal atau filter pencarian.</span></div>
        @else
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead><tr><th>Kode</th><th>Pelanggan</th><th>Lapangan</th><th>Tanggal</th><th>Jam</th><th>Total</th><th>Status</th><th>Pembayaran</th><th>Aksi</th></tr></thead>
                    <tbody>
                    @foreach ($reservations as $reservation)
                        @php
                            $detail = $reservation->details->first();
                            $payment = $reservation->payments->sortByDesc('created_at')->first();
                            $statusClass = in_array($reservation->status, ['confirmed', 'completed'], true) ? 'status-success' : (str_starts_with($reservation->status, 'pending') ? 'status-pending' : 'status-neutral');
                        @endphp
                        <tr>
                            <td><strong>{{ $reservation->reservation_code }}</strong></td>
                            <td><strong>{{ $reservation->customer?->name ?? 'Pelanggan tidak tersedia' }}</strong><small>{{ $reservation->customer?->email }}</small></td>
                            <td>{{ $detail?->field?->name ?? 'Lapangan tidak tersedia' }}</td>
                            <td>{{ $reservation->start_datetime->timezone(config('app.timezone'))->format('d M Y') }}</td>
                            <td>{{ $reservation->start_datetime->timezone(config('app.timezone'))->format('H:i') }}–{{ $reservation->end_datetime->timezone(config('app.timezone'))->format('H:i') }}</td>
                            <td>Rp {{ number_format((float) $reservation->total_amount, 0, ',', '.') }}</td>
                            <td><span class="status-badge {{ $statusClass }}">{{ str_replace('_', ' ', ucfirst($reservation->status)) }}</span></td>
                            <td>{{ $payment ? str_replace('_', ' ', ucfirst($payment->status)) : 'Belum dibuat' }}</td>
                            <td><a class="table-action" href="{{ route('tenant.reservations.show', $reservation) }}">Detail</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $reservations->links() }}</div>
        @endif
    </section>
@endsection
