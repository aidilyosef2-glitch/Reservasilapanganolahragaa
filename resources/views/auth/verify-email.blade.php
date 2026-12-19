@extends('layouts.app')

@section('title', 'Verifikasi Email')

@section('content')
    <section class="auth-card">
        <p class="eyebrow">Verifikasi email</p>
        <h1 class="page-title">Periksa kotak masuk</h1>
        <p class="muted">Sebelum melanjutkan, verifikasi alamat email melalui tautan yang kami kirim.</p>
        @include('components.form-errors')
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button class="button button-primary button-full" type="submit">Kirim ulang tautan verifikasi</button>
        </form>
    </section>
@endsection
