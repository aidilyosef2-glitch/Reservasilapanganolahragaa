@extends('layouts.super-admin')

@section('title', 'Aktivitas Sistem')
@section('page-heading', 'Aktivitas Sistem')

@section('content')
    <div class="dashboard-welcome compact-welcome">
        <div>
            <p class="eyebrow">Audit platform</p>
            <h2>Riwayat aktivitas</h2>
            <p>Audit log yang tercatat untuk seluruh tenant dan aktivitas platform.</p>
        </div>
    </div>

    <section class="dashboard-panel">
        <form method="GET" action="{{ route('super-admin.activity') }}" class="dashboard-filter-form activity-filter-form">
            <label>Dari <input type="date" name="from" value="{{ $filters['from'] }}" required></label>
            <label>Sampai <input type="date" name="to" value="{{ $filters['to'] }}" required></label>
            <label class="filter-search">Cari aktivitas <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Tenant, pengguna, atau aktivitas"></label>
            <button class="button button-secondary" type="submit">Terapkan</button>
            <a class="filter-reset" href="{{ route('super-admin.activity') }}">Reset</a>
        </form>

        @if ($activity->isEmpty())
            <div class="dashboard-empty-state">
                <x-super-admin.icon name="activity" />
                <strong>Tidak ada aktivitas ditemukan</strong>
                <span>Ubah rentang tanggal atau kata kunci pencarian.</span>
            </div>
        @else
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead>
                    <tr><th>Tenant</th><th>Aktivitas</th><th>Pengguna</th><th>Tanggal aktivitas</th><th>Status</th></tr>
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
@endsection
