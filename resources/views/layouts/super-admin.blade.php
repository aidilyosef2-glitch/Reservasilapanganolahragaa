<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Super Admin') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="super-admin-shell">
    <div class="super-admin-backdrop" id="super-admin-backdrop" hidden></div>
    <aside class="super-admin-sidebar" id="super-admin-sidebar" aria-label="Navigasi Super Admin">
        <a class="admin-brand" href="{{ route('super-admin.dashboard') }}">
            <span class="admin-brand-mark">S</span>
            <span><strong>Sport Reserve</strong><small>Panel platform</small></span>
        </a>

        <div class="sidebar-section-label">MENU UTAMA</div>
        <nav class="super-admin-nav">
            @php
                $navigation = [
                    ['label' => 'Dashboard', 'route' => 'super-admin.dashboard', 'icon' => 'dashboard', 'active' => 'super-admin.dashboard'],
                    ['label' => 'Manajemen Tenant', 'route' => 'super-admin.tenants.index', 'icon' => 'tenants', 'active' => 'super-admin.tenants.*'],
                    ['label' => 'Manajemen Pengguna', 'route' => 'super-admin.modules.show', 'params' => ['module' => 'users'], 'module' => 'users', 'icon' => 'users', 'active' => 'super-admin.modules.show'],
                    ['label' => 'Data Lapangan', 'route' => 'super-admin.modules.show', 'params' => ['module' => 'fields'], 'module' => 'fields', 'icon' => 'fields', 'active' => 'super-admin.modules.show'],
                    ['label' => 'Data Reservasi', 'route' => 'super-admin.modules.show', 'params' => ['module' => 'reservations'], 'module' => 'reservations', 'icon' => 'calendar', 'active' => 'super-admin.modules.show'],
                    ['label' => 'Data Pembayaran', 'route' => 'super-admin.modules.show', 'params' => ['module' => 'payments'], 'module' => 'payments', 'icon' => 'payments', 'active' => 'super-admin.modules.show'],
                    ['label' => 'Laporan', 'route' => 'super-admin.modules.show', 'params' => ['module' => 'reports'], 'module' => 'reports', 'icon' => 'reports', 'active' => 'super-admin.modules.show'],
                    ['label' => 'Aktivitas Sistem', 'route' => 'super-admin.activity', 'icon' => 'activity', 'active' => 'super-admin.activity'],
                    ['label' => 'Pengaturan', 'route' => 'super-admin.modules.show', 'params' => ['module' => 'settings'], 'module' => 'settings', 'icon' => 'settings', 'active' => 'super-admin.modules.show'],
                ];
            @endphp
            @foreach ($navigation as $item)
                @php
                    $isActive = request()->routeIs($item['active'])
                        && (!isset($item['module']) || request()->route('module') === $item['module']);
                @endphp
                <a class="admin-nav-link @if ($isActive) is-active @endif" href="{{ route($item['route'], $item['params'] ?? []) }}">
                    <x-super-admin.icon :name="$item['icon']" />
                    <span>{{ $item['label'] }}</span>
                </a>
            @endforeach
        </nav>

        <div class="sidebar-bottom">
            <div class="sidebar-user">
                <span class="user-avatar">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                <span><strong>{{ auth()->user()->name }}</strong><small>Super Admin</small></span>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="admin-nav-link sidebar-logout" type="submit">
                    <x-super-admin.icon name="logout" />
                    <span>Logout</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="super-admin-main">
        <header class="super-admin-topbar">
            <div class="topbar-title-wrap">
                <button class="sidebar-toggle" id="super-admin-toggle" type="button" aria-label="Buka navigasi" aria-expanded="false">
                    <x-super-admin.icon name="menu" />
                </button>
                <div>
                    <span class="topbar-eyebrow">SUPER ADMIN</span>
                    <h1>@yield('page-heading', 'Dashboard')</h1>
                </div>
            </div>
            <div class="topbar-actions">
                <a class="notification-link" href="{{ route('notifications.index') }}" aria-label="Notifikasi">
                    <x-super-admin.icon name="bell" />
                    @if (auth()->user()->unreadNotifications()->count() > 0)
                        <span class="notification-count">{{ auth()->user()->unreadNotifications()->count() }}</span>
                    @endif
                </a>
                <a class="topbar-profile" href="{{ route('profile.edit') }}">
                    <span class="user-avatar">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                    <span>{{ auth()->user()->name }}</span>
                    <x-super-admin.icon name="chevron" />
                </a>
            </div>
        </header>

        <main class="super-admin-content" id="super-admin-content">
            @if (session('status'))
                <div class="notice notice-success" role="status">{{ session('status') }}</div>
            @endif
            @yield('content')
        </main>
    </div>

    <div class="super-admin-loading" id="super-admin-loading" hidden role="status" aria-live="polite">
        <span class="loading-spinner" aria-hidden="true"></span>
        <span>Memuat halaman...</span>
    </div>
</body>
</html>
