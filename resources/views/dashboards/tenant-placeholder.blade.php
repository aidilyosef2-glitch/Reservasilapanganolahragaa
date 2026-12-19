@extends('layouts.tenant-admin')

@section('title', $module)
@section('page-heading', $module)

@section('content')
    <section class="dashboard-panel placeholder-panel">
        <span class="placeholder-icon"><x-super-admin.icon name="reports" /></span>
        <p class="eyebrow">Modul berikutnya</p>
        <h2>{{ $module }}</h2>
        <p class="muted">Modul ini belum tersedia. Dashboard dan data reservasi tenant tetap dibatasi pada tenant yang terhubung dengan akun Anda.</p>
        <a class="button button-primary" href="{{ route('tenant.dashboard') }}">Kembali ke Dashboard</a>
    </section>
@endsection
