@extends('layouts.app')

@section('title', 'Masuk')

@section('content')
    <section class="auth-card">
        <p class="eyebrow">Selamat datang kembali</p>
        <h1 class="page-title">Masuk ke akun</h1>
        <p class="muted">Admin Tenant perlu mengisi slug tenant. Pelanggan dan Super Admin dapat login tanpa slug; pelanggan dapat memilih tenant opsional.</p>
        @include('components.form-errors')

        <form method="POST" action="{{ route('login') }}" class="form-stack">
            @csrf
            <label>
                Email
                <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
            </label>
            <label>
                Slug tenant <span class="optional">(wajib untuk akun tenant)</span>
                <input type="text" name="tenant_slug" value="{{ old('tenant_slug') }}" autocomplete="organization" placeholder="contoh: arena-badminton">
            </label>
            <label>
                Password
                <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <label class="checkbox-row">
                <input type="checkbox" name="remember" value="1">
                <span>Ingat saya</span>
            </label>
            <button class="button button-primary button-full" type="submit">Masuk</button>
        </form>
        <div class="auth-links">
            <a href="{{ route('password.request') }}">Lupa password?</a>
            <a href="{{ route('register') }}">Buat akun pelanggan</a>
        </div>
    </section>
@endsection
