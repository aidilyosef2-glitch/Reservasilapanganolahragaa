<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Field;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SuperAdminDashboardService
{
    public function dashboard(
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?string $search,
        ?string $status,
    ): array {
        return [
            'statistics' => $this->statistics(),
            'charts' => $this->charts($from, $to),
            'tenants' => $this->recentTenants($from, $to, $search, $status),
            'activity' => $this->recentActivity($from, $to, $search, 8),
        ];
    }

    public function activityPage(CarbonImmutable $from, CarbonImmutable $to, ?string $search): LengthAwarePaginator
    {
        return $this->recentActivity($from, $to, $search, 15);
    }

    private function statistics(): array
    {
        $verifiedPayments = Payment::query()
            ->whereIn('status', ['paid', 'verified'])
            ->where(function (Builder $query): void {
                $query->whereNotNull('paid_at')
                    ->orWhereNotNull('verified_at');
            })
            ->whereHas('reservation', fn (Builder $query) => $query->whereNotIn('status', [
                'cancelled',
                'canceled',
                'cancelled_by_customer',
                'cancelled_by_admin',
                'rejected',
                'expired',
            ]));

        return [
            'tenants' => Tenant::query()->count(),
            'active_tenants' => Tenant::query()->where('status', 'active')->count(),
            'inactive_tenants' => Tenant::query()->whereIn('status', ['inactive', 'suspended'])->count(),
            'users' => User::query()->count(),
            'fields' => Field::query()->count(),
            'reservations' => Reservation::query()->count(),
            'pending_reservations' => Reservation::query()
                ->whereIn('status', ['pending_payment', 'pending_confirmation'])
                ->count(),
            'completed_reservations' => Reservation::query()->where('status', 'completed')->count(),
            'verified_payments' => (clone $verifiedPayments)->count(),
            'revenue' => (float) (clone $verifiedPayments)->sum(DB::raw('COALESCE(amount_paid, amount)')),
        ];
    }

    private function charts(CarbonImmutable $from, CarbonImmutable $to): array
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
            default => throw new \RuntimeException("Database driver [{$driver}] is not supported for dashboard charts."),
        };

        $reservationsByMonth = Reservation::query()
            ->whereBetween('start_datetime', [$from, $to])
            ->selectRaw(sprintf($monthExpression, 'start_datetime').' as month_key, COUNT(*) as total')
            ->groupBy('month_key')
            ->pluck('total', 'month_key');

        $paidAt = 'COALESCE(paid_at, verified_at)';
        $revenueByMonth = Payment::query()
            ->whereIn('status', ['paid', 'verified'])
            ->where(function (Builder $query): void {
                $query->whereNotNull('paid_at')
                    ->orWhereNotNull('verified_at');
            })
            ->whereBetween(DB::raw($paidAt), [$from, $to])
            ->whereHas('reservation', fn (Builder $query) => $query->whereNotIn('status', [
                'cancelled',
                'canceled',
                'cancelled_by_customer',
                'cancelled_by_admin',
                'rejected',
                'expired',
            ]))
            ->selectRaw(sprintf($monthExpression, $paidAt).' as month_key, SUM(COALESCE(amount_paid, amount)) as total')
            ->groupBy('month_key')
            ->pluck('total', 'month_key');

        $tenantGrowthByMonth = Tenant::query()
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw(sprintf($monthExpression, 'created_at').' as month_key, COUNT(*) as total')
            ->groupBy('month_key')
            ->pluck('total', 'month_key');

        $reservationStatuses = Reservation::query()
            ->whereBetween('start_datetime', [$from, $to])
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->orderBy('status')
            ->pluck('total', 'status');

        $reservationStatusLabels = [
            'pending_payment' => 'Menunggu pembayaran',
            'pending_confirmation' => 'Menunggu konfirmasi',
            'confirmed' => 'Dikonfirmasi',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            'canceled' => 'Dibatalkan',
            'expired' => 'Kedaluwarsa',
            'rejected' => 'Ditolak',
        ];

        $fillMonthlySeries = static fn ($grouped): array => array_map(
            static fn (string $key): float|int => $grouped->has($key) ? (float) $grouped->get($key) : 0,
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
            'tenant_growth' => [
                'labels' => $monthLabels,
                'values' => $fillMonthlySeries($tenantGrowthByMonth),
                'has_data' => $tenantGrowthByMonth->isNotEmpty(),
            ],
            'reservation_status' => [
                'labels' => $reservationStatuses->keys()
                    ->map(fn (string $status) => $reservationStatusLabels[$status] ?? ucfirst(str_replace('_', ' ', $status)))
                    ->all(),
                'values' => $reservationStatuses->values()->map(fn ($total) => (int) $total)->all(),
                'has_data' => $reservationStatuses->isNotEmpty(),
            ],
        ];
    }

    private function recentTenants(
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?string $search,
        ?string $status,
    ): LengthAwarePaginator {
        return Tenant::query()
            ->when($search, function (Builder $query, string $value): void {
                $query->where(function (Builder $tenants) use ($value): void {
                    $tenants->where('name', 'like', '%'.$value.'%')
                        ->orWhere('slug', 'like', '%'.$value.'%')
                        ->orWhere('email', 'like', '%'.$value.'%');
                });
            })
            ->when($status, fn (Builder $query, string $value) => $query->where('status', $value))
            ->whereBetween('created_at', [$from, $to])
            ->latest()
            ->paginate(5, ['*'], 'tenant_page')
            ->withQueryString();
    }

    private function recentActivity(
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?string $search,
        int $perPage,
    ): LengthAwarePaginator {
        return AuditLog::query()
            ->with(['tenant', 'user'])
            ->whereBetween('created_at', [$from, $to])
            ->when($search, function (Builder $query, string $value): void {
                $query->where(function (Builder $logs) use ($value): void {
                    $logs->where('action', 'like', '%'.$value.'%')
                        ->orWhereHas('tenant', fn (Builder $tenants) => $tenants->where('name', 'like', '%'.$value.'%'))
                        ->orWhereHas('user', fn (Builder $users) => $users->where('name', 'like', '%'.$value.'%'));
                });
            })
            ->latest()
            ->paginate($perPage, ['*'], 'activity_page')
            ->withQueryString();
    }
}
