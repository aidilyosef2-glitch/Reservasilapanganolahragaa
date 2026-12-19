@extends('layouts.app')

@section('title', 'Registrasi Pelanggan')

@section('content')
    <section class="auth-card">
        <p class="eyebrow">Akun pelanggan</p>
        <h1 class="page-title">Buat akun</h1>
        <p class="muted">Akun pelanggan dapat digunakan di berbagai tenant. Slug tenant bersifat opsional dan dapat menghubungkan akun ke tenant tersebut.</p>
        @include('components.form-errors')

        <form method="POST" action="{{ route('register') }}" class="form-stack">
            @csrf
            <label>
                Nama lengkap
                <input type="text" name="name" value="{{ old('name') }}" autocomplete="name" required>
            </label>
            <label>
                Email
                <input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
            </label>
            <label>
                Slug tenant <span class="optional">(opsional)</span>
                <input type="text" name="tenant_slug" value="{{ old('tenant_slug') }}" placeholder="Contoh: arena-olahraga">
            </label>
            <label>
                Password <span class="optional">Minimal 12 karakter</span>
                <input type="password" name="password" autocomplete="new-password" required>
            </label>
            <label>
                Konfirmasi password
                <input type="password" name="password_confirmation" autocomplete="new-password" required>
            </label>
            <button class="button button-primary button-full" type="submit">Daftar</button>
        </form>
        <p class="auth-bottom">Sudah memiliki akun? <a href="{{ route('login') }}">Masuk</a></p>
    </section>
@endsection
