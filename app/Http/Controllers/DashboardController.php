<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\CustomerReservationService;
use App\Services\SuperAdminDashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function superAdmin(Request $request, SuperAdminDashboardService $dashboard): View
    {
        [$from, $to, $filters] = $this->dashboardFilters($request);

        return view('dashboards.super-admin', [
            ...$dashboard->dashboard($from, $to, $filters['q'] ?: null, $filters['status'] ?: null),
            'filters' => $filters,
            'notificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function activity(Request $request, SuperAdminDashboardService $dashboard): View
    {
        [$from, $to, $filters] = $this->dashboardFilters($request, includeStatus: false);

        return view('dashboards.super-admin-activity', [
            'activity' => $dashboard->activityPage($from, $to, $filters['q'] ?: null),
            'filters' => $filters,
            'notificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function placeholder(Request $request, string $module): View
    {
        $modules = [
            'users' => 'Manajemen Pengguna',
            'fields' => 'Data Lapangan',
            'reservations' => 'Data Reservasi',
            'payments' => 'Data Pembayaran',
            'reports' => 'Laporan',
            'settings' => 'Pengaturan',
        ];
        abort_unless(isset($modules[$module]), 404);

        return view('dashboards.super-admin-placeholder', [
            'module' => $modules[$module],
            'notificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    private function dashboardFilters(Request $request, bool $includeStatus = true): array
    {
        $rules = [
            'q' => ['nullable', 'string', 'max:150'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ];

        if ($includeStatus) {
            $rules['status'] = ['nullable', Rule::in(['active', 'inactive', 'suspended'])];
        }

        $validated = $request->validate($rules);
        $from = isset($validated['from'])
            ? CarbonImmutable::createFromFormat('Y-m-d', $validated['from'])->startOfDay()
            : now()->toImmutable()->subMonths(11)->startOfMonth();
        $to = isset($validated['to'])
            ? CarbonImmutable::createFromFormat('Y-m-d', $validated['to'])->endOfDay()
            : now()->toImmutable()->endOfDay();

        if ($from->greaterThan($to)) {
            throw ValidationException::withMessages([
                'from' => 'Tanggal awal harus sama dengan atau lebih awal dari tanggal akhir.',
            ]);
        }

        if ($from->addMonths(24)->lessThan($to)) {
            throw ValidationException::withMessages([
                'to' => 'Rentang filter maksimal 24 bulan.',
            ]);
        }

        return [
            $from,
            $to,
            [
                'q' => $validated['q'] ?? '',
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
                'status' => $validated['status'] ?? '',
            ],
        ];
    }

    public function customer(Request $request, CustomerReservationService $reservations): View
    {
        return view('dashboards.customer', [
            'reservations' => $reservations->paginate($request->user()),
        ]);
    }

    public function tenantDetails(Request $request, Tenant $tenant): View
    {
        $tenant->load(['admins' => fn ($query) => $query->orderBy('name')]);

        return view('dashboards.tenant-details', [
            'tenant' => $tenant,
            'canManageTenants' => $request->user()->isSuperAdmin(),
        ]);
    }
}
