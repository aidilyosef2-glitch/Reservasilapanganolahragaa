<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\TenantReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TenantReportController extends Controller
{
    private const PERIODS = ['day', 'week', 'month', 'year', 'custom'];

    private const RESERVATION_STATUSES = [
        'pending_payment',
        'pending_confirmation',
        'confirmed',
        'rejected',
        'cancelled',
        'completed',
        'expired',
    ];

    public function index(Request $request, TenantReportService $reports): View
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless(
            $tenant instanceof Tenant
                && (int) $tenant->id === (int) $request->user()->tenant_id
                && $request->user()->hasRole('tenant-admin'),
            404
        );

        $period = (string) $request->input('period', 'month');
        $validated = $request->validate([
            'period' => ['nullable', Rule::in(self::PERIODS)],
            'from' => [
                Rule::requiredIf($period === 'custom'),
                'nullable',
                'required_with:to',
                'date_format:Y-m-d',
            ],
            'to' => [
                Rule::requiredIf($period === 'custom'),
                'nullable',
                'required_with:from',
                'date_format:Y-m-d',
            ],
            'status' => ['nullable', Rule::in(self::RESERVATION_STATUSES)],
            'field_id' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:150'],
        ]);
        $period = $validated['period'] ?? 'month';
        $now = CarbonImmutable::now(config('app.timezone'));

        if (isset($validated['from'], $validated['to'])) {
            $from = CarbonImmutable::createFromFormat(
                '!Y-m-d',
                $validated['from'],
                config('app.timezone'),
            )->startOfDay();
            $to = CarbonImmutable::createFromFormat(
                '!Y-m-d',
                $validated['to'],
                config('app.timezone'),
            )->endOfDay();
        } else {
            [$from, $to] = match ($period) {
                'day' => [$now->startOfDay(), $now->endOfDay()],
                'week' => [
                    $now->startOfWeek(CarbonImmutable::MONDAY),
                    $now->endOfWeek(CarbonImmutable::SUNDAY),
                ],
                'year' => [$now->startOfYear(), $now->endOfYear()],
                default => [$now->startOfMonth(), $now->endOfMonth()],
            };
        }

        if ($from->greaterThan($to)) {
            throw ValidationException::withMessages([
                'from' => 'Tanggal awal harus sama dengan atau lebih awal dari tanggal akhir.',
            ]);
        }
        if ($from->addMonths(24)->lessThan($to)) {
            throw ValidationException::withMessages([
                'to' => 'Rentang laporan maksimal 24 bulan.',
            ]);
        }

        $fields = $reports->fields((int) $tenant->id);
        $fieldId = isset($validated['field_id']) ? (int) $validated['field_id'] : null;
        if ($fieldId !== null && ! $fields->contains(fn ($field) => (int) $field->id === $fieldId)) {
            abort(404);
        }

        return view('tenant.reports.index', [
            ...$reports->report(
                (int) $tenant->id,
                $from,
                $to,
                $period,
                $validated['status'] ?? null,
                $fieldId,
                trim($validated['q'] ?? '') ?: null,
            ),
            'tenant' => $tenant,
            'fields' => $fields,
            'periods' => self::PERIODS,
            'statuses' => self::RESERVATION_STATUSES,
            'filters' => [
                'period' => $period,
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
                'status' => $validated['status'] ?? '',
                'field_id' => $fieldId ?? '',
                'q' => $validated['q'] ?? '',
            ],
            'notificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }
}
