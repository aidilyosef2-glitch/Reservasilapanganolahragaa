@extends('layouts.app')

@section('title', 'Reset Password')

@section('content')
    <section class="auth-card">
        <p class="eyebrow">Pemulihan akun</p>
        <h1 class="page-title">Atur password baru</h1>
        @include('components.form-errors')

        <form method="POST" action="{{ route('password.update') }}" class="form-stack">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="email" value="{{ $email }}">
            <input type="hidden" name="tenant_slug" value="{{ $tenantSlug }}">
            <label>Password baru <input type="password" name="password" autocomplete="new-password" required></label>
            <label>Konfirmasi password <input type="password" name="password_confirmation" autocomplete="new-password" required></label>
            <button class="button button-primary button-full" type="submit">Simpan password baru</button>
        </form>
    </section>
@endsection
