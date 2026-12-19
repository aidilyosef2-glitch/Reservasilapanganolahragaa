@extends('layouts.tenant-admin')

@section('title', 'Metode Pembayaran')
@section('page-heading', 'Metode Pembayaran')

@section('content')
    @include('components.form-errors')
    <div class="dashboard-welcome compact-welcome">
        <div><p class="eyebrow">Pengaturan {{ $tenant->name }}</p><h2>Metode pembayaran</h2><p>Data rekening dan QRIS hanya ditampilkan untuk tenant ini. Metode nonaktif tidak terlihat oleh pelanggan.</p></div>
        <a class="button button-secondary" href="{{ route('tenant.payments.index') }}">Lihat transaksi</a>
    </div>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Tambah metode</h2><p>Transfer bank, QRIS, atau tunai di lokasi.</p></div></div>
        @include('tenant.payments._method-form', ['method' => null])
    </section>

    @forelse ($methods as $method)
        <section class="dashboard-panel">
            <div class="dashboard-panel-heading">
                <div><h2>{{ $method->display_name }}</h2><p>{{ ucfirst(str_replace('_', ' ', $method->method_type)) }}</p></div>
                <span class="status-badge {{ $method->is_active ? 'status-success' : 'status-neutral' }}">{{ $method->is_active ? 'Aktif' : 'Nonaktif' }}</span>
            </div>
            @include('tenant.payments._method-form', ['method' => $method])
        </section>
    @empty
        <section class="dashboard-panel"><div class="dashboard-empty-state"><strong>Belum ada metode pembayaran</strong><span>Tambahkan metode agar pelanggan dapat menyelesaikan tagihan.</span></div></section>
    @endforelse
@endsection
