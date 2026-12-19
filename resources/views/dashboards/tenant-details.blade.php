@extends('layouts.app')

@section('title', 'Detail Tenant')

@section('content')
    @include('components.form-errors')

    <section class="panel">
        <p class="eyebrow">Profil tenant</p>
        <div class="tenant-detail-heading">
            <div>
                <h1 class="page-title">{{ $tenant->name }}</h1>
                <p class="muted">{{ $tenant->slug }}</p>
            </div>
            <span class="pill pill-{{ $tenant->status }}">{{ $tenant->status }}</span>
        </div>
        <dl class="details-list">
            <div><dt>Email</dt><dd>{{ $tenant->email ?? 'Belum diisi' }}</dd></div>
            <div><dt>Telepon</dt><dd>{{ $tenant->phone ?? 'Belum diisi' }}</dd></div>
            <div><dt>Alamat</dt><dd>{{ $tenant->address ?? 'Belum diisi' }}</dd></div>
            <div><dt>Dibuat</dt><dd>{{ $tenant->created_at->format('d M Y H:i') }}</dd></div>
        </dl>
        @if ($canManageTenants)
            <a class="button button-secondary" href="{{ route('super-admin.dashboard') }}">Kembali ke daftar tenant</a>
        @else
            <a class="button button-secondary" href="{{ route('tenant.dashboard') }}">Kembali ke dashboard</a>
        @endif
    </section>

    @if ($canManageTenants)
        <section class="panel">
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">Pengaturan</p>
                    <h2>Informasi tenant</h2>
                </div>
            </div>
            <form method="POST" action="{{ route('super-admin.tenants.update', $tenant) }}" class="form-grid">
                @csrf
                @method('PUT')
                <label>Nama tempat olahraga <input name="name" value="{{ old('name', $tenant->name) }}" required maxlength="150"></label>
                <label>Slug <input name="slug" value="{{ old('slug', $tenant->slug) }}" required maxlength="150"></label>
                <label>Email <input type="email" name="email" value="{{ old('email', $tenant->email) }}" maxlength="150"></label>
                <label>Nomor telepon <input name="phone" value="{{ old('phone', $tenant->phone) }}" maxlength="30"></label>
                <label class="form-grid-wide">Alamat <textarea name="address" rows="3" maxlength="2000">{{ old('address', $tenant->address) }}</textarea></label>
                <label>URL logo <input type="url" name="logo_url" value="{{ old('logo_url', $tenant->logo_url) }}" maxlength="255"></label>
                <div class="form-grid-action"><button class="button button-primary" type="submit">Simpan perubahan</button></div>
            </form>

            <div class="status-management">
                <h3>Status operasional</h3>
                <p class="muted">Tenant nonaktif atau ditangguhkan tidak dapat menjalankan aktivitas operasional. Data historis tetap disimpan.</p>
                <form method="POST" action="{{ route('super-admin.tenants.status', $tenant) }}" class="filter-form">
                    @csrf
                    @method('PATCH')
                    <label>
                        Status tenant
                        <select name="status" required>
                            @foreach (['active' => 'Aktif', 'inactive' => 'Nonaktif', 'suspended' => 'Ditangguhkan'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', $tenant->status) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="button button-secondary" type="submit">Perbarui status</button>
                </form>
            </div>
        </section>

        <section class="panel">
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">Akun pengelola</p>
                    <h2>Admin Tenant</h2>
                </div>
            </div>

            <form method="POST" action="{{ route('super-admin.tenants.admins.store', $tenant) }}" class="form-grid admin-create-form">
                @csrf
                <label>Nama admin <input name="name" value="{{ old('name') }}" required maxlength="150"></label>
                <label>Email admin <input type="email" name="email" value="{{ old('email') }}" required maxlength="150"></label>
                <label>Password sementara <input type="password" name="password" autocomplete="new-password" required minlength="12"></label>
                <label>Konfirmasi password <input type="password" name="password_confirmation" autocomplete="new-password" required minlength="12"></label>
                <div class="form-grid-action"><button class="button button-primary" type="submit">Tambahkan admin</button></div>
            </form>

            @forelse ($tenant->admins as $admin)
                <div class="admin-management">
                    <div class="admin-management-heading">
                        <div>
                            <strong>{{ $admin->name }}</strong>
                            <span class="muted">{{ $admin->email }} · {{ $admin->email_verified_at ? 'Email terverifikasi' : 'Email belum terverifikasi' }}</span>
                        </div>
                        <span class="pill pill-{{ $admin->status }}">{{ $admin->status }}</span>
                    </div>
                    <form method="POST" action="{{ route('super-admin.tenants.admins.update', [$tenant, $admin]) }}" class="form-grid">
                        @csrf
                        @method('PUT')
                        <label>Nama <input name="name" value="{{ $admin->name }}" required maxlength="150"></label>
                        <label>Email <input type="email" name="email" value="{{ $admin->email }}" required maxlength="150"></label>
                        <div class="form-grid-action"><button class="button button-secondary" type="submit">Simpan akun</button></div>
                    </form>
                    <form method="POST" action="{{ route('super-admin.tenants.admins.status', [$tenant, $admin]) }}" class="inline-status-form">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ $admin->status === 'active' ? 'inactive' : 'active' }}">
                        <button class="text-action" type="submit">{{ $admin->status === 'active' ? 'Nonaktifkan akun' : 'Aktifkan akun' }}</button>
                    </form>
                </div>
            @empty
                <p class="empty-state">Belum ada Admin Tenant. Tambahkan akun pertama menggunakan formulir di atas.</p>
            @endforelse
        </section>
    @endif
@endsection
