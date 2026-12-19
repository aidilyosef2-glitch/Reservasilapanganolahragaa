@extends('layouts.tenant-admin')

@section('title', 'Manajemen Lapangan')
@section('page-heading', 'Manajemen Lapangan')

@section('content')
    @include('components.form-errors')

    <div class="dashboard-welcome compact-welcome">
        <div>
            <p class="eyebrow">Inventaris tenant</p>
            <h2>Lapangan olahraga</h2>
            <p>Kelola lapangan, harga, foto, dan fasilitas milik {{ $tenant->name }}.</p>
        </div>
        <a class="button button-primary" href="{{ route('tenant.fields.create') }}">
            <x-super-admin.icon name="fields" />
            <span>Tambah lapangan</span>
        </a>
    </div>

    <section class="dashboard-filter-panel" aria-label="Pencarian dan filter lapangan">
        <div>
            <strong>{{ number_format($fields->total(), 0, ',', '.') }} lapangan</strong>
            <span>Data yang ditampilkan hanya milik tenant ini.</span>
        </div>
        <form method="GET" action="{{ route('tenant.fields.index') }}" class="dashboard-filter-form">
            <label class="filter-search">
                Cari nama/deskripsi
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Nama atau deskripsi">
            </label>
            <label>
                Kategori
                <select name="sport_id">
                    <option value="">Semua kategori</option>
                    @foreach ($sports as $sport)
                        <option value="{{ $sport->id }}" @selected((string) $filters['sport_id'] === (string) $sport->id)>{{ $sport->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                Status
                <select name="status">
                    <option value="">Semua status</option>
                    @foreach (['available' => 'Tersedia', 'maintenance' => 'Maintenance', 'inactive' => 'Nonaktif'] as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button button-secondary" type="submit">Terapkan</button>
            <a class="filter-reset" href="{{ route('tenant.fields.index') }}">Reset</a>
        </form>
    </section>

    <div class="field-management-shortcuts">
        <a class="button button-secondary" href="{{ route('tenant.sports.index') }}">Kelola kategori olahraga</a>
        <a class="button button-secondary" href="{{ route('tenant.facilities.index') }}">Kelola fasilitas</a>
    </div>

    @if ($fields->isEmpty())
        <section class="dashboard-panel dashboard-empty-state">
            <x-super-admin.icon name="fields" />
            <strong>Belum ada lapangan yang cocok</strong>
            <span>Tambahkan lapangan atau ubah filter yang digunakan.</span>
        </section>
    @else
        <section class="fields-card-grid" aria-label="Kartu lapangan">
            @foreach ($fields as $field)
                @php
                    $lowestPrice = $field->prices->sortBy('price')->first();
                    $statusClass = match ($field->status) {
                        'available', 'active' => 'status-success',
                        'maintenance' => 'status-pending',
                        default => 'status-neutral',
                    };
                @endphp
                <article class="field-card">
                    <a class="field-card-media" href="{{ route('tenant.fields.show', $field) }}">
                        @if ($field->photos->isNotEmpty())
                            <img src="{{ Storage::disk('public')->url($field->photos->first()->path) }}" alt="Foto {{ $field->name }}" loading="lazy" referrerpolicy="no-referrer">
                        @else
                            <span><x-super-admin.icon name="fields" /></span>
                        @endif
                    </a>
                    <div class="field-card-body">
                        <div class="field-card-heading">
                            <div><p>{{ $field->sport?->name ?? 'Kategori tidak tersedia' }}</p><h2>{{ $field->name }}</h2></div>
                            <span class="status-badge {{ $statusClass }}">{{ $field->status === 'available' ? 'Tersedia' : $field->status }}</span>
                        </div>
                        <p class="field-card-description">{{ $field->description ?: 'Belum ada deskripsi lapangan.' }}</p>
                        <div class="field-card-meta">
                            @if ($field->capacity)<span>Kapasitas {{ $field->capacity }} pemain</span>@endif
                            @if ($lowestPrice)<strong>Mulai Rp {{ number_format((float) $lowestPrice->price, 0, ',', '.') }}/jam</strong>@else<strong>Harga belum diatur</strong>@endif
                        </div>
                        <div class="field-card-actions">
                            <a class="table-action" href="{{ route('tenant.fields.show', $field) }}">Detail</a>
                            <a class="table-action" href="{{ route('tenant.fields.edit', $field) }}">Edit</a>
                        </div>
                    </div>
                </article>
            @endforeach
        </section>

        <section class="dashboard-panel fields-table-desktop">
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead><tr><th>Lapangan</th><th>Kategori</th><th>Permukaan</th><th>Kapasitas</th><th>Harga mulai</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                    @foreach ($fields as $field)
                        @php
                            $lowestPrice = $field->prices->sortBy('price')->first();
                            $statusClass = match ($field->status) {
                                'available', 'active' => 'status-success',
                                'maintenance' => 'status-pending',
                                default => 'status-neutral',
                            };
                        @endphp
                        <tr>
                            <td><strong>{{ $field->name }}</strong><small>{{ $field->venue?->name }}</small></td>
                            <td>{{ $field->sport?->name ?? '—' }}</td>
                            <td>{{ $field->surface_type ?: '—' }}</td>
                            <td>{{ $field->capacity ? $field->capacity.' pemain' : '—' }}</td>
                            <td>{{ $lowestPrice ? 'Rp '.number_format((float) $lowestPrice->price, 0, ',', '.').'/jam' : 'Belum diatur' }}</td>
                            <td><span class="status-badge {{ $statusClass }}">{{ $field->status === 'available' ? 'Tersedia' : $field->status }}</span></td>
                            <td class="table-actions">
                                <a class="table-action" href="{{ route('tenant.fields.show', $field) }}">Detail</a>
                                <a class="table-action" href="{{ route('tenant.fields.edit', $field) }}">Edit</a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="pagination-wrap">{{ $fields->links() }}</div>
    @endif
@endsection
