@extends('layouts.tenant-admin')

@section('title', 'Profil Tempat Olahraga')
@section('page-heading', 'Profil Tempat Olahraga')

@section('content')
    @include('components.form-errors')

    <section class="dashboard-panel tenant-profile-edit-panel">
        <div class="dashboard-panel-heading">
            <div><h2>Informasi tenant</h2><p>Perubahan hanya berlaku untuk tempat olahraga yang terhubung dengan akun Anda.</p></div>
            <span class="status-badge status-{{ $tenant->status }}">{{ $tenant->status }}</span>
        </div>

        <form method="POST" action="{{ route('tenant.profile.update') }}" class="dashboard-form-grid">
            @csrf
            @method('PUT')
            <label>Nama tempat olahraga <input name="name" value="{{ old('name', $tenant->name) }}" required maxlength="150"></label>
            <label>Email <input type="email" name="email" value="{{ old('email', $tenant->email) }}" maxlength="150"></label>
            <label>Nomor telepon <input name="phone" value="{{ old('phone', $tenant->phone) }}" maxlength="30"></label>
            <label class="form-wide">Alamat <textarea name="address" rows="3" maxlength="2000">{{ old('address', $tenant->address) }}</textarea></label>
            <label class="form-wide">URL logo <input type="url" name="logo_url" value="{{ old('logo_url', $tenant->logo_url) }}" maxlength="255"></label>
            <p class="tenant-profile-note">Slug dan status tenant dikelola oleh Super Admin dan tidak dapat diubah dari halaman ini.</p>
            <div class="dashboard-form-action">
                <a class="button button-secondary" href="{{ route('tenant.dashboard') }}">Kembali</a>
                <button class="button button-primary" type="submit">Simpan perubahan</button>
            </div>
        </form>
    </section>
@endsection
