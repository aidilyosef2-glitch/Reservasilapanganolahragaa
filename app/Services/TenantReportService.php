<?php

namespace App\Services;

use App\Models\Field;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Scopes\TenantScope;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TenantReportService
{
    private const CANCELLED_RESERVATION_STATUSES = [
        'cancelled',
        'canceled',
        'cancelled_by_customer',
        'cancelled_by_admin',
        'rejected',
        'expired',
    ];

    private const CANCELLED_STATUSES = [
        'cancelled',
        'canceled',
        'cancelled_by_customer',
        'cancelled_by_admin',
    ];

    public function fields(int $tenantId): Collection
    {
        return Field::query()->forTenant($tenantId)->orderBy('name')->get();
    }

    public function report(
        int $tenantId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        string $period,
        ?string $reservationStatus,
        ?int $fieldId,
        ?string $search,
    ): array {
        return [
            'summary' => $this->summary($tenantId, $from, $to),
            'revenueChart' => $this->revenueChart($tenantId, $from, $to, $period),
            'revenuePayments' => $this->revenuePayments($tenantId, $from, $to),
            'reservations' => $this->reservations(
                $tenantId,
                $from,
                $to,
                $reservationStatus,
                $fieldId,
                $search,
            ),
        ];
    }

    private function summary(int $tenantId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $paidPayments = $this->validPaidPayments($tenantId);
        $this->wherePaidBetween($paidPayments, $from, $to);

        $reservations = Reservation::query()
            ->forTenant($tenantId)
            ->whereBetween('start_datetime', [$from, $to]);

        return [
            'revenue' => (float) (clone $paidPayments)->sum(DB::raw('COALESCE(payments.amount_paid, payments.amount)')),
            'successful_transactions' => (clone $paidPayments)->count(),
            'reservations' => (clone $reservations)->count(),
            'completed_reservations' => (clone $reservations)->where('status', 'completed')->count(),
            'cancelled_reservations' => (clone $reservations)->whereIn('status', self::CANCELLED_STATUSES)->count(),
            'waiting_verification' => Payment::query()
                ->forTenant($tenantId)
                ->whereIn('status', ['waiting_verification', 'cash_due'])
                ->whereBetween('updated_at', [$from, $to])
                ->count(),
            'rejected_payments' => Payment::query()
                ->forTenant($tenantId)
                ->where('status', 'rejected')
                ->whereBetween('updated_at', [$from, $to])
                ->count(),
        ];
    }

    private function revenueChart(
        int $tenantId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        string $period,
    ): array {
        $dailyTotals = $this->validPaidPayments($tenantId);
        $this->wherePaidBetween($dailyTotals, $from, $to);
        $dailyTotals = $dailyTotals
            ->selectRaw('DATE(COALESCE(payments.paid_at, payments.verified_at)) as paid_date')
            ->selectRaw('SUM(COALESCE(payments.amount_paid, payments.amount)) as total')
            ->groupBy('paid_date')
            ->orderBy('paid_date')
            ->get()
            ->keyBy('paid_date');

        [$keys, $labels] = $this->chartBuckets($from, $to, $period);
        $totals = array_fill_keys($keys, 0.0);

        foreach ($dailyTotals as $date => $row) {
            $paidDate = CarbonImmutable::parse((string) $date, config('app.timezone'));
            $key = $this->chartKey($paidDate, $period);
            if (array_key_exists($key, $totals)) {
                $totals[$key] += (float) $row->total;
            }
        }

        return [
            'labels' => $labels,
            'values' => array_values($totals),
            'has_data' => $dailyTotals->isNotEmpty(),
        ];
    }

    private function chartBuckets(
        CarbonImmutable $from,
        CarbonImmutable $to,
        string $period,
    ): array {
        $keys = [];
        $labels = [];
        if (in_array($period, ['day', 'custom'], true)) {
            $cursor = $from->startOfDay();
            $last = $to->startOfDay();
            while ($cursor <= $last) {
                $keys[] = $cursor->format('Y-m-d');
                $labels[] = $cursor->format('d M');
                $cursor = $cursor->addDay();
            }
        } elseif ($period === 'week') {
            $cursor = $from->startOfWeek(CarbonImmutable::MONDAY);
            $last = $to->startOfWeek(CarbonImmutable::MONDAY);
            while ($cursor <= $last) {
                $keys[] = $cursor->format('Y-m-d');
                $labels[] = $cursor->format('d M').'–'.$cursor->endOfWeek(CarbonImmutable::SUNDAY)->format('d M');
                $cursor = $cursor->addWeek();
            }
        } elseif ($period === 'year') {
            $cursor = $from->startOfYear();
            $last = $to->startOfYear();
            while ($cursor <= $last) {
                $keys[] = $cursor->format('Y');
                $labels[] = $cursor->format('Y');
                $cursor = $cursor->addYear();
            }
        } else {
            $cursor = $from->startOfMonth();
            $last = $to->startOfMonth();
            $monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            while ($cursor <= $last) {
                $keys[] = $cursor->format('Y-m');
                $labels[] = $monthNames[(int) $cursor->format('n') - 1].' '.$cursor->format('Y');
                $cursor = $cursor->addMonth();
            }
        }

        return [$keys, $labels];
    }

    private function chartKey(CarbonImmutable $date, string $period): string
    {
        return match ($period) {
            'day', 'custom' => $date->format('Y-m-d'),
            'week' => $date->startOfWeek(CarbonImmutable::MONDAY)->format('Y-m-d'),
            'year' => $date->format('Y'),
            default => $date->format('Y-m'),
        };
    }

    private function revenuePayments(
        int $tenantId,
        CarbonImmutable $from,
        CarbonImmutable $to,
    ): LengthAwarePaginator {
        $payments = $this->validPaidPayments($tenantId);
        $this->wherePaidBetween($payments, $from, $to);

        return $payments
            ->with([
                'customer',
                'paymentMethod' => fn (Relation $query) => $query->forTenant($tenantId),
                'reservation' => fn (Relation $query) => $query
                    ->forTenant($tenantId)
                    ->with([
                        'details' => fn (Relation $details) => $details
                            ->forTenant($tenantId)
                            ->with([
                                'field' => fn (Relation $fields) => $fields
                                    ->forTenant($tenantId)
                                    ->with('sport'),
                            ]),
                    ]),
            ])
            ->orderByRaw('COALESCE(payments.paid_at, payments.verified_at) DESC')
            ->paginate(15, ['*'], 'revenue_page')
            ->withQueryString();
    }

    private function reservations(
        int $tenantId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?string $status,
        ?int $fieldId,
        ?string $search,
    ): LengthAwarePaginator {
        return Reservation::query()
            ->forTenant($tenantId)
            ->with([
                'customer',
                'details' => fn (Relation $details) => $details
                    ->forTenant($tenantId)
                    ->with([
                        'field' => fn (Relation $fields) => $fields
                            ->forTenant($tenantId)
                            ->with('sport'),
                    ]),
            ])
            ->whereBetween('start_datetime', [$from, $to])
            ->when($status, function (Builder $query, string $value): void {
                if ($value === 'cancelled') {
                    $query->whereIn('status', self::CANCELLED_STATUSES);

                    return;
                }

                $query->where('status', $value);
            })
            ->when($fieldId, fn (Builder $query, int $value) => $query->whereHas(
                'details',
                fn (Builder $details) => $details->forTenant($tenantId)->where('field_id', $value),
            ))
            ->when($search, function (Builder $query, string $value) use ($tenantId): void {
                $query->where(function (Builder $reservations) use ($value, $tenantId): void {
                    $reservations->where('reservation_code', 'like', '%'.$value.'%')
                        ->orWhereHas('customer', fn (Builder $customers) => $customers
                            ->where('name', 'like', '%'.$value.'%'))
                        ->orWhereHas('details', fn (Builder $details) => $details
                            ->forTenant($tenantId)
                            ->whereHas('field', fn (Builder $fields) => $fields
                                ->forTenant($tenantId)
                                ->where('name', 'like', '%'.$value.'%')));
                });
            })
            ->latest('start_datetime')
            ->paginate(15, ['*'], 'reservation_page')
            ->withQueryString();
    }

    private function validPaidPayments(int $tenantId): Builder
    {
        return Payment::query()
            ->forTenant($tenantId)
            ->whereIn('payments.status', ['paid', 'verified'])
            ->where(function (Builder $query): void {
                $query->whereNotNull('payments.paid_at')
                    ->orWhereNotNull('payments.verified_at');
            })
            ->whereHas('reservation', fn (Builder $reservation) => $reservation
                ->forTenant($tenantId)
                ->whereNotIn('status', self::CANCELLED_RESERVATION_STATUSES));
    }

    private function wherePaidBetween(
        Builder $query,
        CarbonImmutable $from,
        CarbonImmutable $to,
    ): void {
        $query->whereBetween(
            DB::raw('COALESCE(payments.paid_at, payments.verified_at)'),
            [$from, $to],
        );
    }
}
