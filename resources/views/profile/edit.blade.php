@extends('layouts.app')

@section('title', 'Profil Pengguna')

@section('content')
    <section class="panel profile-panel">
        <p class="eyebrow">Pengaturan akun</p>
        <h1 class="page-title">Profil pengguna</h1>
        <p class="muted">Anda sedang mengubah profil akun Anda sendiri.</p>
        @include('components.form-errors')

        <form method="POST" action="{{ route('profile.update') }}" class="form-stack">
            @csrf
            @method('PUT')
            <label>Nama lengkap <input name="name" value="{{ old('name', $user->name) }}" required></label>
            <label>Email
                <input type="email" name="email" value="{{ old('email', $user->email) }}" required>
                @if (! $user->hasVerifiedEmail())
                    <span class="field-help">Email belum diverifikasi.</span>
                @endif
            </label>
            @if ($user->tenant)
                <label>Tenant <input value="{{ $user->tenant->name }}" disabled></label>
            @endif
            <button class="button button-primary" type="submit">Simpan profil</button>
        </form>
    </section>

    <section class="panel profile-panel">
        <p class="eyebrow">Keamanan</p>
        <h2>Ubah password</h2>
        <form method="POST" action="{{ route('profile.password') }}" class="form-stack">
            @csrf
            @method('PUT')
            <label>Password saat ini <input type="password" name="current_password" autocomplete="current-password" required></label>
            <label>Password baru <input type="password" name="password" autocomplete="new-password" minlength="12" required></label>
            <label>Konfirmasi password baru <input type="password" name="password_confirmation" autocomplete="new-password" minlength="12" required></label>
            <button class="button button-secondary" type="submit">Perbarui password</button>
        </form>
    </section>
@endsection
