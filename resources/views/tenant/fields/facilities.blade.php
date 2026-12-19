@extends('layouts.tenant-admin')

@section('title', 'Fasilitas Lapangan')
@section('page-heading', 'Fasilitas Lapangan')

@section('content')
    @include('components.form-errors')

    <div class="dashboard-welcome compact-welcome">
        <div><p class="eyebrow">Fasilitas tenant</p><h2>Kelola fasilitas</h2><p>Fasilitas dapat digunakan pada banyak lapangan dalam tenant ini.</p></div>
        <a class="button button-secondary" href="{{ route('tenant.fields.index') }}">Kembali ke lapangan</a>
    </div>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Tambah fasilitas</h2><p>Contoh: toilet, parkir, mushola, WiFi, atau shower.</p></div></div>
        <form method="POST" action="{{ route('tenant.facilities.store') }}" class="facility-form">
            @csrf
            <label>Nama fasilitas <input name="name" value="{{ old('name') }}" maxlength="100" required></label>
            <label>Deskripsi <input name="description" value="{{ old('description') }}" maxlength="1000"></label>
            <button class="button button-primary" type="submit">Tambah fasilitas</button>
        </form>
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Daftar fasilitas</h2><p>{{ $facilities->total() }} fasilitas milik tenant ini</p></div></div>
        @if ($facilities->isEmpty())
            <div class="dashboard-empty-state"><strong>Belum ada fasilitas</strong><span>Tambahkan fasilitas menggunakan formulir di atas.</span></div>
        @else
            <div class="facility-management-list">
                @foreach ($facilities as $facility)
                    <article class="facility-management-card">
                        <div class="facility-management-heading">
                            <div><strong>{{ $facility->name }}</strong><span>{{ $usage[$facility->id] ?? 0 }} lapangan menggunakan fasilitas ini</span></div>
                            <span class="status-badge {{ $facility->is_active ? 'status-success' : 'status-neutral' }}">{{ $facility->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                        </div>
                        <form method="POST" action="{{ route('tenant.facilities.update', $facility) }}" class="facility-form">
                            @csrf
                            @method('PUT')
                            <label>Nama <input name="name" value="{{ $facility->name }}" maxlength="100" required></label>
                            <label>Deskripsi <input name="description" value="{{ $facility->description }}" maxlength="1000"></label>
                            <button class="button button-secondary" type="submit">Simpan perubahan</button>
                        </form>
                        <form method="POST" action="{{ route('tenant.facilities.status', $facility) }}" class="inline-status-form">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $facility->is_active ? 0 : 1 }}">
                            <button class="text-action" type="submit">{{ $facility->is_active ? 'Nonaktifkan' : 'Aktifkan kembali' }}</button>
                            @if (($usage[$facility->id] ?? 0) > 0)<span class="muted">Relasi ke lapangan tetap disimpan.</span>@endif
                        </form>
                    </article>
                @endforeach
            </div>
            <div class="pagination-wrap">{{ $facilities->links() }}</div>
        @endif
    </section>
@endsection
