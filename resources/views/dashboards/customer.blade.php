@extends('layouts.app')

@section('title', 'Halaman Pelanggan')

@section('content')
    @include('components.form-errors')
    <div class="dashboard-heading">
        <div>
            <p class="eyebrow">Akun pelanggan</p>
            <h1 class="page-title">Halo, {{ auth()->user()->name }}</h1>
            <p class="muted">Temukan lapangan dari berbagai tempat olahraga dan kelola reservasi Anda.</p>
        </div>
    </div>
    <section class="customer-dashboard-actions">
        <a class="button button-primary" href="{{ route('customer.fields.index') }}">Cari lapangan</a>
        <a class="button button-secondary" href="{{ route('customer.reservations.index') }}">Lihat semua reservasi</a>
        <a class="button button-secondary" href="{{ route('profile.edit') }}">Profil saya</a>
    </section>
    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Reservasi terbaru</h2><p>Riwayat reservasi Anda di seluruh tenant.</p></div></div>
        @if ($reservations->isEmpty())
            <div class="dashboard-empty-state"><strong>Belum ada reservasi</strong><span>Jelajahi daftar lapangan untuk memulai pemesanan.</span></div>
        @else
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead><tr><th>Kode</th><th>Lapangan</th><th>Jadwal</th><th>Total</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                    @foreach ($reservations as $reservation)
                        @php($detail = $reservation->details->first())
                        <tr>
                            <td><strong>{{ $reservation->reservation_code }}</strong></td>
                            <td>{{ $detail?->field?->name ?? 'Lapangan tidak tersedia' }}</td>
                            <td>{{ $reservation->start_datetime->timezone(config('app.timezone'))->format('d M Y H:i') }}</td>
                            <td>Rp {{ number_format((float) $reservation->total_amount, 0, ',', '.') }}</td>
                            <td>{{ str_replace('_', ' ', ucfirst($reservation->status)) }}</td>
                            <td><a class="table-action" href="{{ route('customer.reservations.show', $reservation) }}">Detail</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
