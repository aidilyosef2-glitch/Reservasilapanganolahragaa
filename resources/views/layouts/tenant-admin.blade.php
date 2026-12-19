<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin Tenant') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="super-admin-shell tenant-admin-shell">
    <div class="super-admin-backdrop" id="super-admin-backdrop" hidden></div>
    <aside class="super-admin-sidebar tenant-admin-sidebar" id="super-admin-sidebar" aria-label="Navigasi Admin Tenant">
        <a class="admin-brand" href="{{ route('tenant.dashboard') }}">
            <span class="admin-brand-mark">S</span>
            <span><strong>Sport Reserve</strong><small>Panel tenant</small></span>
        </a>

        <div class="sidebar-section-label">OPERASIONAL</div>
        <nav class="super-admin-nav">
            @php
                $navigation = [
                    ['label' => 'Dashboard', 'route' => 'tenant.dashboard', 'icon' => 'dashboard', 'active' => 'tenant.dashboard'],
                    ['label' => 'Profil Tempat Olahraga', 'route' => 'tenant.profile.edit', 'icon' => 'tenants', 'active' => 'tenant.profile.*'],
                    ['label' => 'Manajemen Lapangan', 'route' => 'tenant.fields.index', 'icon' => 'fields', 'active' => 'tenant.fields.*'],
                    ['label' => 'Harga Sewa', 'route' => 'tenant.modules.show', 'params' => ['module' => 'prices'], 'module' => 'prices', 'icon' => 'payments', 'active' => 'tenant.modules.show'],
                    ['label' => 'Jadwal Operasional', 'route' => 'tenant.schedule.index', 'icon' => 'calendar', 'active' => 'tenant.schedule.*'],
                    ['label' => 'Data Reservasi', 'route' => 'tenant.reservations.index', 'icon' => 'calendar', 'active' => 'tenant.reservations.*'],
                    ['label' => 'Data Pelanggan', 'route' => 'tenant.modules.show', 'params' => ['module' => 'customers'], 'module' => 'customers', 'icon' => 'users', 'active' => 'tenant.modules.show'],
                    ['label' => 'Pembayaran', 'route' => 'tenant.payments.index', 'icon' => 'payments', 'active' => 'tenant.payments.*'],
                    ['label' => 'Laporan', 'route' => 'tenant.reports.index', 'icon' => 'reports', 'active' => 'tenant.reports.*'],
                    ['label' => 'Pengaturan Akun', 'route' => 'profile.edit', 'icon' => 'settings', 'active' => 'profile.*'],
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
                <span><strong>{{ auth()->user()->name }}</strong><small>Admin Tenant</small></span>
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

    <div class="super-admin-main tenant-admin-main">
        <header class="super-admin-topbar">
            <div class="topbar-title-wrap">
                <button class="sidebar-toggle" id="super-admin-toggle" type="button" aria-label="Buka navigasi" aria-expanded="false">
                    <x-super-admin.icon name="menu" />
                </button>
                <div>
                    <span class="topbar-eyebrow">ADMIN TENANT · {{ auth()->user()->tenant?->name }}</span>
                    <h1>@yield('page-heading', 'Dashboard')</h1>
                </div>
            </div>
            <div class="topbar-actions">
                <a class="notification-link" href="{{ route('notifications.index') }}" aria-label="Notifikasi">
                    <x-super-admin.icon name="bell" />
                    @if (auth()->user()->unreadNotifications()->where('tenant_id', auth()->user()->tenant_id)->count() > 0)
                        <span class="notification-count">{{ auth()->user()->unreadNotifications()->where('tenant_id', auth()->user()->tenant_id)->count() }}</span>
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
