@extends('layouts.app')

@section('title', 'Lupa Password')

@section('content')
    <section class="auth-card">
        <p class="eyebrow">Pemulihan akun</p>
        <h1 class="page-title">Lupa password?</h1>
        <p class="muted">Masukkan email dan slug tenant. Super Admin dapat mengosongkan slug tenant.</p>
        @include('components.form-errors')

        <form method="POST" action="{{ route('password.email') }}" class="form-stack">
            @csrf
            <label>Email <input type="email" name="email" value="{{ old('email') }}" required></label>
            <label>Slug tenant <input type="text" name="tenant_slug" value="{{ old('tenant_slug') }}"></label>
            <button class="button button-primary button-full" type="submit">Kirim tautan reset</button>
        </form>
        <p class="auth-bottom"><a href="{{ route('login') }}">Kembali ke login</a></p>
    </section>
@endsection
