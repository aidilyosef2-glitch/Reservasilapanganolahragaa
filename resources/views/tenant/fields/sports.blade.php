@extends('layouts.tenant-admin')

@section('title', 'Kategori Olahraga')
@section('page-heading', 'Kategori Olahraga')

@section('content')
    @include('components.form-errors')

    <div class="dashboard-welcome compact-welcome">
        <div><p class="eyebrow">Kategori lapangan</p><h2>Olahraga</h2><p>Kategori global dapat digunakan semua tenant; kategori khusus hanya dikelola oleh tenant pemiliknya.</p></div>
        <a class="button button-secondary" href="{{ route('tenant.fields.index') }}">Kembali ke lapangan</a>
    </div>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Tambah kategori khusus</h2><p>Nama kategori harus unik. Kategori global disediakan platform.</p></div></div>
        <form method="POST" action="{{ route('tenant.sports.store') }}" class="inline-create-form">
            @csrf
            <label>Nama kategori
                <input name="name" value="{{ old('name') }}" maxlength="100" required placeholder="Contoh: Padel">
            </label>
            <button class="button button-primary" type="submit">Tambah kategori</button>
        </form>
    </section>

    <section class="dashboard-panel">
        <div class="dashboard-panel-heading"><div><h2>Daftar kategori</h2><p>{{ $sports->count() }} kategori dapat dipilih tenant ini</p></div></div>
        <div class="sport-category-list">
            @forelse ($sports as $sport)
                @php $isGlobal = $sport->tenant_id === null; @endphp
                <article class="sport-category-card">
                    <div class="sport-category-card-heading">
                        <div>
                            <strong>{{ $sport->name }}</strong>
                            <span>{{ $isGlobal ? 'Kategori global' : 'Kategori tenant' }} · {{ $fieldCounts[$sport->id] ?? 0 }} lapangan</span>
                        </div>
                        <span class="status-badge {{ $sport->is_active ? 'status-success' : 'status-neutral' }}">{{ $sport->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    </div>
                    @if ($isGlobal)
                        <p class="muted">Kategori global dikelola oleh platform dan hanya dapat dipilih selama aktif.</p>
                    @else
                        <form method="POST" action="{{ route('tenant.sports.update', $sport) }}" class="inline-create-form">
                            @csrf
                            @method('PUT')
                            <label>Nama kategori
                                <input name="name" value="{{ $sport->name }}" maxlength="100" required>
                            </label>
                            <button class="button button-secondary" type="submit">Simpan nama</button>
                        </form>
                        <form method="POST" action="{{ route('tenant.sports.status', $sport) }}" class="inline-status-form">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $sport->is_active ? 0 : 1 }}">
                            <button class="text-action" type="submit">{{ $sport->is_active ? 'Nonaktifkan kategori' : 'Aktifkan kategori' }}</button>
                            @if (($fieldCounts[$sport->id] ?? 0) > 0)
                                <span class="muted">Lapangan yang sudah memakai kategori tetap menyimpan riwayatnya.</span>
                            @endif
                        </form>
                    @endif
                </article>
            @empty
                <div class="dashboard-empty-state"><strong>Belum ada kategori olahraga</strong></div>
            @endforelse
        </div>
    </section>
@endsection
