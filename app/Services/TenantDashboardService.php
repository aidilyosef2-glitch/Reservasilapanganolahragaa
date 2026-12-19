<?php

namespace App\Services;

use App\Models\Field;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationDetail;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

class TenantDashboardService
{
    private const CANCELLED_STATUSES = [
        'cancelled',
        'canceled',
        'cancelled_by_customer',
        'cancelled_by_admin',
        'rejected',
        'expired',
    ];

    public function __construct(
        private readonly ReservationPaymentService $payments,
    ) {}

    public function dashboard(
        int $tenantId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?string $search,
        ?string $status,
    ): array {
        $this->expireDueHolds($tenantId);
        $today = CarbonImmutable::now(config('app.timezone'));

        return [
            'tenant' => Tenant::query()->whereKey($tenantId)->firstOrFail(),
            'statistics' => $this->statistics($tenantId, $today),
            'charts' => $this->charts($tenantId, $from, $to),
            'reservations' => $this->recentReservations($tenantId, $from, $to, $search, $status),
            'todaySchedule' => $this->todaySchedule($tenantId, $today),
            'newReservationCount' => Reservation::query()
                ->forTenant($tenantId)
                ->whereBetween('created_at', [$today->startOfDay(), $today->endOfDay()])
                ->count(),
        ];
    }

    public function reservation(int $tenantId, int $reservationId): Reservation
    {
        return Reservation::query()
            ->forTenant($tenantId)
            ->with([
                'customer',
                'details' => fn (Relation $query) => $query->forTenant($tenantId)
                    ->with(['field' => fn (Relation $fields) => $fields->forTenant($tenantId)]),
                'payments' => fn (Relation $query) => $query->forTenant($tenantId)
                    ->with(['paymentMethod' => fn (Relation $methods) => $methods->forTenant($tenantId)])
                    ->latest(),
            ])
            ->whereKey($reservationId)
            ->firstOrFail();
    }

    public function reservationsPage(
        int $tenantId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?string $search,
        ?string $status,
        ?int $fieldId,
    ): LengthAwarePaginator {
        $this->expireDueHolds($tenantId);

        return $this->recentReservations($tenantId, $from, $to, $search, $status, $fieldId);
    }

    private function expireDueHolds(int $tenantId): void
    {
        $this->payments->expireDueForTenant($tenantId);
    }

    private function statistics(int $tenantId, CarbonImmutable $today): array
    {
        $reservations = Reservation::query()->forTenant($tenantId);
        $verifiedPayments = $this->verifiedPayments($tenantId);

        return [
            'fields' => Field::query()->forTenant($tenantId)->count(),
            'reservations' => (clone $reservations)->count(),
            'today_reservations' => (clone $reservations)
                ->whereBetween('start_datetime', [$today->startOfDay(), $today->endOfDay()])
                ->count(),
            'pending_reservations' => (clone $reservations)->where('status', 'pending_confirmation')->count(),
            'confirmed_reservations' => (clone $reservations)->where('status', 'confirmed')->count(),
            'completed_reservations' => (clone $reservations)->where('status', 'completed')->count(),
            'cancelled_reservations' => (clone $reservations)->whereIn('status', [
                'cancelled',
                'canceled',
                'cancelled_by_customer',
                'cancelled_by_admin',
            ])->count(),
            'customers' => (clone $reservations)->distinct()->count('customer_id'),
            'verified_payments' => (clone $verifiedPayments)->count(),
            'revenue' => (float) (clone $verifiedPayments)->sum(DB::raw('COALESCE(amount_paid, amount)')),
        ];
    }

    private function verifiedPayments(int $tenantId): Builder
    {
        return Payment::query()
            ->forTenant($tenantId)
            ->whereIn('status', ['paid', 'verified'])
            ->where(function (Builder $query): void {
                $query->whereNotNull('paid_at')
                    ->orWhereNotNull('verified_at');
            })
            ->whereHas('reservation', fn (Builder $query) => $query
                ->forTenant($tenantId)
                ->whereNotIn('status', self::CANCELLED_STATUSES));
    }

    private function charts(int $tenantId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $monthKeys = [];
        $monthLabels = [];
        $cursor = $from->startOfMonth();
        $lastMonth = $to->startOfMonth();
        $monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        while ($cursor <= $lastMonth) {
            $monthKeys[] = $cursor->format('Y-m');
            $monthLabels[] = $monthNames[(int) $cursor->format('n') - 1].' '.$cursor->format('Y');
            $cursor = $cursor->addMonth();
        }

        $driver = DB::connection()->getDriverName();
        $monthExpression = match ($driver) {
            'mysql' => "DATE_FORMAT(%s, '%%Y-%%m')",
            'sqlite' => "strftime('%%Y-%%m', %s)",
            default => throw new \RuntimeException("Database driver [{$driver}] is not supported for tenant dashboard charts."),
        };

        $reservationsByMonth = Reservation::query()
            ->forTenant($tenantId)
            ->whereBetween('start_datetime', [$from, $to])
            ->selectRaw(sprintf($monthExpression, 'start_datetime').' as month_key, COUNT(*) as total')
            ->groupBy('month_key')
            ->pluck('total', 'month_key');

        $paidAt = 'COALESCE(paid_at, verified_at)';
        $revenueByMonth = $this->verifiedPayments($tenantId)
            ->whereBetween(DB::raw($paidAt), [$from, $to])
            ->selectRaw(sprintf($monthExpression, $paidAt).' as month_key, SUM(COALESCE(amount_paid, amount)) as total')
            ->groupBy('month_key')
            ->pluck('total', 'month_key');

        $reservationStatuses = Reservation::query()
            ->forTenant($tenantId)
            ->whereBetween('start_datetime', [$from, $to])
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->orderBy('status')
            ->pluck('total', 'status');

        $popularFields = DB::table('reservation_details as details')
            ->join('fields', 'fields.id', '=', 'details.field_id')
            ->join('reservations', 'reservations.id', '=', 'details.reservation_id')
            ->where('details.tenant_id', $tenantId)
            ->where('fields.tenant_id', $tenantId)
            ->where('reservations.tenant_id', $tenantId)
            ->whereBetween('details.start_datetime', [$from, $to])
            ->whereNotIn('reservations.status', self::CANCELLED_STATUSES)
            ->select('fields.name')
            ->selectRaw('COUNT(details.id) as total')
            ->groupBy('fields.id', 'fields.name')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $statusLabels = [
            'pending_payment' => 'Menunggu pembayaran',
            'pending_confirmation' => 'Menunggu konfirmasi',
            'confirmed' => 'Dikonfirmasi',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            'canceled' => 'Dibatalkan',
            'cancelled_by_customer' => 'Dibatalkan pelanggan',
            'cancelled_by_admin' => 'Dibatalkan admin',
            'expired' => 'Kedaluwarsa',
            'rejected' => 'Ditolak',
        ];

        $fillMonthlySeries = static fn ($grouped): array => array_map(
            static fn (string $key): float => $grouped->has($key) ? (float) $grouped->get($key) : 0.0,
            $monthKeys,
        );

        return [
            'reservations' => [
                'labels' => $monthLabels,
                'values' => $fillMonthlySeries($reservationsByMonth),
                'has_data' => $reservationsByMonth->isNotEmpty(),
            ],
            'revenue' => [
                'labels' => $monthLabels,
                'values' => $fillMonthlySeries($revenueByMonth),
                'has_data' => $revenueByMonth->isNotEmpty(),
            ],
            'reservation_status' => [
                'labels' => $reservationStatuses->keys()
                    ->map(fn (string $value) => $statusLabels[$value] ?? ucfirst(str_replace('_', ' ', $value)))
                    ->all(),
                'values' => $reservationStatuses->values()->map(fn ($total) => (int) $total)->all(),
                'has_data' => $reservationStatuses->isNotEmpty(),
            ],
            'popular_fields' => [
                'labels' => $popularFields->pluck('name')->all(),
                'values' => $popularFields->map(fn ($field) => (int) $field->total)->all(),
                'has_data' => $popularFields->isNotEmpty(),
            ],
        ];
    }

    private function recentReservations(
        int $tenantId,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?string $search,
        ?string $status,
        ?int $fieldId = null,
    ): LengthAwarePaginator {
        return Reservation::query()
            ->forTenant($tenantId)
            ->with([
                'customer',
                'details' => fn (Relation $query) => $query->forTenant($tenantId)
                    ->with(['field' => fn (Relation $fields) => $fields->forTenant($tenantId)]),
                'payments' => fn (Relation $query) => $query->forTenant($tenantId)->latest(),
            ])
            ->whereBetween('start_datetime', [$from, $to])
            ->when($status, fn (Builder $query, string $value) => $query->where('status', $value))
            ->when($fieldId, fn (Builder $query, int $value) => $query->whereHas(
                'details',
                fn (Builder $details) => $details->forTenant($tenantId)->where('field_id', $value),
            ))
            ->when($search, function (Builder $query, string $value) use ($tenantId): void {
                $query->where(function (Builder $reservations) use ($value, $tenantId): void {
                    $reservations->where('reservation_code', 'like', '%'.$value.'%')
                        ->orWhereHas('customer', fn (Builder $customers) => $customers->where('name', 'like', '%'.$value.'%'))
                        ->orWhereHas('details', fn (Builder $details) => $details
                            ->forTenant($tenantId)
                            ->whereHas('field', fn (Builder $fields) => $fields
                                ->forTenant($tenantId)
                                ->where('name', 'like', '%'.$value.'%')));
                });
            })
            ->latest('start_datetime')
            ->paginate(8, ['*'], 'reservation_page')
            ->withQueryString();
    }

    private function todaySchedule(int $tenantId, CarbonImmutable $today): Collection
    {
        return ReservationDetail::query()
            ->forTenant($tenantId)
            ->whereBetween('start_datetime', [$today->startOfDay(), $today->endOfDay()])
            ->whereHas('reservation', fn (Builder $query) => $query
                ->forTenant($tenantId)
                ->whereNotIn('status', self::CANCELLED_STATUSES))
            ->with([
                'field' => fn (Relation $query) => $query->forTenant($tenantId),
                'reservation' => fn (Relation $query) => $query->forTenant($tenantId)->with('customer'),
            ])
            ->orderBy('start_datetime')
            ->get();
    }
}
