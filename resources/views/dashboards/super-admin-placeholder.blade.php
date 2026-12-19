@extends('layouts.super-admin')

@section('title', $module)
@section('page-heading', $module)

@section('content')
    <section class="dashboard-panel placeholder-panel">
        <span class="placeholder-icon"><x-super-admin.icon name="reports" /></span>
        <p class="eyebrow">Modul berikutnya</p>
        <h2>{{ $module }}</h2>
        <p class="muted">Modul ini belum dikembangkan. Menu sudah disiapkan agar navigasi tetap jelas dan tidak mengarah ke halaman yang rusak.</p>
        <a class="button button-primary" href="{{ route('super-admin.dashboard') }}">Kembali ke Dashboard</a>
    </section>
@endsection
