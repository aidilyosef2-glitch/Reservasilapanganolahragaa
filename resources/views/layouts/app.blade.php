<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Sport Reserve') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-shell">
    <header class="app-header">
        <a class="brand" href="{{ route('home') }}">
            <span class="brand-mark" aria-hidden="true">R</span>
            <span>Sport Reserve</span>
        </a>
        <nav class="app-nav" aria-label="Navigasi akun">
            @auth
                @if (auth()->user()->dashboardRoute())
                    <a href="{{ route(auth()->user()->dashboardRoute()) }}">Dashboard</a>
                @endif
                @if (auth()->user()->hasRole('customer'))
                    <a href="{{ route('customer.fields.index') }}">Cari Lapangan</a>
                    <a href="{{ route('customer.reservations.index') }}">Reservasi Saya</a>
                    <a href="{{ route('customer.payments.index') }}">Transaksi</a>
                @endif
                <a class="app-notification-link" href="{{ route('notifications.index') }}" aria-label="Notifikasi">
                    <x-super-admin.icon name="bell" />
                    @if (auth()->user()->unreadNotifications()->count() > 0)
                        <span class="notification-count">{{ auth()->user()->unreadNotifications()->count() }}</span>
                    @endif
                </a>
                <a href="{{ route('profile.edit') }}">Profil</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="link-button" type="submit">Keluar</button>
                </form>
            @else
                <a href="{{ route('login') }}">Masuk</a>
                <a class="nav-action" href="{{ route('register') }}">Daftar</a>
            @endauth
        </nav>
    </header>

    <main class="page-container">
        @if (session('status'))
            <div class="notice notice-success" role="status">{{ session('status') }}</div>
        @endif
        @yield('content')
    </main>

    <footer class="app-footer">
        <span>&copy; {{ date('Y') }} Sport Reserve</span>
        <span>Sistem Reservasi Lapangan Olahraga</span>
    </footer>
</body>
</html>
