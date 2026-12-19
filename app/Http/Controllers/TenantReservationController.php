<?php

namespace App\Http\Controllers;

use App\Models\Field;
use App\Models\Reservation;
use App\Models\Tenant;
use App\Services\TenantDashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TenantReservationController extends Controller
{
    private const STATUSES = [
        'pending_payment',
        'pending_confirmation',
        'confirmed',
        'rejected',
        'cancelled',
        'cancelled_by_customer',
        'cancelled_by_admin',
        'completed',
        'expired',
    ];

    public function index(Request $request, TenantDashboardService $dashboard): View
    {
        Gate::authorize('viewAny', Reservation::class);
        $tenant = $this->authorizedTenant($request);
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'field_id' => ['nullable', 'integer', 'min:1'],
        ]);

        if (
            isset($validated['field_id'])
            && ! Field::query()->forTenant((int) $tenant->id)->whereKey($validated['field_id'])->exists()
        ) {
            abort(404);
        }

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

        return view('tenant.reservations.index', [
            'tenant' => $tenant,
            'fields' => Field::query()->forTenant((int) $tenant->id)->orderBy('name')->get(),
            'reservations' => $dashboard->reservationsPage(
                (int) $tenant->id,
                $from,
                $to,
                $validated['q'] ?? null,
                $validated['status'] ?? null,
                isset($validated['field_id']) ? (int) $validated['field_id'] : null,
            ),
            'filters' => [
                'q' => $validated['q'] ?? '',
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
                'status' => $validated['status'] ?? '',
                'field_id' => $validated['field_id'] ?? '',
            ],
            'statuses' => self::STATUSES,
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
}
