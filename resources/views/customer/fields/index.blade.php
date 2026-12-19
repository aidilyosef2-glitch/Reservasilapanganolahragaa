@extends('layouts.app')

@section('title', 'Cari Lapangan')

@section('content')
    @include('components.form-errors')

    <section class="facility-discovery-hero">
        <div class="facility-discovery-copy">
            <p class="eyebrow">Temukan tempat bermainmu</p>
            <h1>Waktunya bergerak.</h1>
            <p>Jelajahi lapangan dari pengelola yang terdaftar, bandingkan fasilitas dan tarif, lalu pesan langsung di sini.</p>
        </div>
        <div class="facility-discovery-badge">
            <span class="facility-discovery-dot"></span>
            Reservasi di platform ini
        </div>
    </section>

    <section class="dashboard-filter-panel customer-field-filter" aria-label="Pencarian dan filter lapangan">
        <form method="GET" action="{{ route('customer.fields.index') }}" class="dashboard-filter-form">
            <label class="filter-search">
                Nama lapangan atau tempat
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cari lapangan atau tenant">
            </label>
            <label>
                Tenant
                <select name="tenant_id">
                    <option value="">Semua tempat</option>
                    @foreach ($tenants as $tenant)
                        <option value="{{ $tenant->id }}" @selected((string) $filters['tenant_id'] === (string) $tenant->id)>{{ $tenant->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                Olahraga
                <select name="sport_id">
                    <option value="">Semua jenis</option>
                    @foreach ($sports as $sport)
                        <option value="{{ $sport->id }}" @selected((string) $filters['sport_id'] === (string) $sport->id)>{{ $sport->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                Harga minimum/jam
                <input type="number" min="0" step="1000" name="minimum_price" value="{{ $filters['minimum_price'] }}">
            </label>
            <label>
                Harga maksimum/jam
                <input type="number" min="0" step="1000" name="maximum_price" value="{{ $filters['maximum_price'] }}">
            </label>
            <button class="button button-secondary" type="submit">Terapkan filter</button>
            <a class="filter-reset" href="{{ route('customer.fields.index') }}">Reset</a>
        </form>
    </section>

    @if ($fields->isEmpty())
        <section class="dashboard-panel dashboard-empty-state">
            <strong>Lapangan tidak ditemukan</strong>
            <span>Ubah kata kunci atau filter, lalu coba lagi.</span>
        </section>
    @else
        <section class="fields-card-grid customer-fields-grid" aria-label="Daftar lapangan">
            @foreach ($fields as $field)
                @php($lowestPrice = $field->prices->sortBy('price')->first())
                <article class="field-card">
                    <a class="field-card-media" href="{{ route('customer.fields.show', $field) }}">
                        @if ($field->photos->isNotEmpty())
                            <img src="{{ Storage::disk('public')->url($field->photos->first()->path) }}" alt="Foto {{ $field->name }}" loading="lazy" referrerpolicy="no-referrer">
                        @else
                            <span>{{ $field->sport?->name ?? 'Lapangan' }}</span>
                        @endif
                        <span class="facility-photo-status">Lapangan tersedia</span>
                    </a>
                    <div class="field-card-body">
                        <div class="field-card-heading">
                            <div><p>{{ $field->sport?->name ?? 'Olahraga' }}</p><h2>{{ $field->name }}</h2></div>
                            <span class="status-badge status-success">Tersedia</span>
                        </div>
                        <p class="customer-field-tenant">{{ $field->tenant?->name }} · {{ $field->venue?->name }}</p>
                        @if ($field->venue?->address)
                            <p class="customer-field-tenant">{{ $field->venue->address }}</p>
                        @endif
                        <p class="field-card-description">{{ $field->description ?: 'Informasi lapangan tersedia pada halaman detail.' }}</p>
                        <div class="field-card-meta">
                            @if ($lowestPrice)
                                <strong><span>Mulai dari</span> Rp {{ number_format((float) $lowestPrice->price, 0, ',', '.') }}/jam</strong>
                            @else
                                <strong>Harga belum diatur</strong>
                            @endif
                        </div>
                        <div class="field-tag-list">
                            @foreach ($field->facilities->take(4) as $facility)
                                <span class="field-tag">{{ $facility->name }}</span>
                            @endforeach
                        </div>
                        <div class="field-card-actions">
                            <a class="button button-primary" href="{{ route('customer.fields.show', $field) }}">Lihat detail & pesan</a>
                        </div>
                    </div>
                </article>
            @endforeach
        </section>
        <div class="pagination-wrap">{{ $fields->links() }}</div>
    @endif
@endsection
