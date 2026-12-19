<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\TenantDashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TenantDashboardController extends Controller
{
    private const RESERVATION_STATUSES = [
        'pending_payment',
        'pending_confirmation',
        'confirmed',
        'completed',
        'cancelled',
        'canceled',
        'cancelled_by_customer',
        'cancelled_by_admin',
        'rejected',
        'expired',
    ];

    public function index(Request $request, TenantDashboardService $dashboard): View
    {
        $tenant = $this->authorizedTenant($request);
        [$from, $to, $filters] = $this->filters($request);

        return view('dashboards.tenant-admin', [
            ...$dashboard->dashboard(
                (int) $tenant->id,
                $from,
                $to,
                $filters['q'] ?: null,
                $filters['status'] ?: null,
            ),
            'filters' => $filters,
            'notificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function showReservation(
        Request $request,
        int $reservation,
        TenantDashboardService $dashboard,
    ): View {
        $tenant = $this->authorizedTenant($request);
        $record = $dashboard->reservation((int) $tenant->id, $reservation);
        Gate::authorize('view', $record);

        return view('dashboards.tenant-reservation-details', [
            'reservation' => $record,
            'tenant' => $tenant,
            'notificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    private function authorizedTenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless(
            $tenant instanceof Tenant
                && (int) $tenant->id === (int) $request->user()->tenant_id
                && $request->user()->hasRole('tenant-admin'),
            404
        );

        return $tenant;
    }

    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::in(self::RESERVATION_STATUSES)],
        ]);

        $now = CarbonImmutable::now(config('app.timezone'));
        $from = isset($validated['from'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $validated['from'], config('app.timezone'))
            : $now->startOfMonth();
        $to = isset($validated['to'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $validated['to'], config('app.timezone'))->endOfDay()
            : $now->endOfDay();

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
}
