<?php

namespace App\Services;

use App\Models\Field;
use App\Models\FieldPhoto;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationDetail;
use App\Models\Scopes\TenantScope;
use App\Models\Sport;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerReservationService
{
    public function __construct(
        private readonly ReservationPaymentService $payments,
        private readonly ReservationNotificationService $notifications,
    ) {}

    public function paginate(User $customer, array $filters = []): LengthAwarePaginator
    {
        $this->expireDueHolds((int) $customer->id);

        $reservations = Reservation::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('customer_id', $customer->id)
            ->when($filters['status'] ?? null, function (Builder $query, string $status): void {
                if ($status === 'cancelled') {
                    $query->whereIn('status', [
                        'cancelled',
                        'canceled',
                        'cancelled_by_customer',
                        'cancelled_by_admin',
                    ]);

                    return;
                }

                $query->where('status', $status);
            })
            ->when($filters['q'] ?? null, function (Builder $query, string $search): void {
                $needle = '%'.$search.'%';
                $query->where(function (Builder $matches) use ($needle): void {
                    $matches->where('reservation_code', 'like', $needle)
                        ->orWhereExists(function ($fields) use ($needle): void {
                            $fields->selectRaw('1')
                                ->from('reservation_details')
                                ->join('fields', 'fields.id', '=', 'reservation_details.field_id')
                                ->whereColumn('reservation_details.reservation_id', 'reservations.id')
                                ->whereColumn('reservation_details.tenant_id', 'reservations.tenant_id')
                                ->whereColumn('fields.tenant_id', 'reservations.tenant_id')
                                ->where('fields.name', 'like', $needle);
                        });
                });
            })
            ->when($filters['from'] ?? null, fn ($query, CarbonImmutable $from) => $query->where('start_datetime', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, CarbonImmutable $to) => $query->where('start_datetime', '<=', $to))
            ->latest('created_at')
            ->paginate(10)
            ->withQueryString();

        $this->loadDetails($reservations->getCollection());
        $this->loadPayments($customer, $reservations->getCollection());

        return $reservations;
    }

    public function statusHistory(Reservation $reservation): Collection
    {
        $paymentIds = Payment::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $reservation->tenant_id)
            ->where('reservation_id', $reservation->id)
            ->select('id');

        return AuditLog::query()
            ->where('tenant_id', $reservation->tenant_id)
            ->where(function (Builder $query) use ($reservation, $paymentIds): void {
                $query->where(function (Builder $reservationLogs) use ($reservation): void {
                    $reservationLogs->where('entity_type', Reservation::class)
                        ->where('entity_id', $reservation->id);
                })->orWhere(function (Builder $paymentLogs) use ($paymentIds): void {
                    $paymentLogs->where('entity_type', Payment::class)
                        ->whereIn('entity_id', $paymentIds);
                });
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    public function findForCustomer(User $customer, int $reservationId): Reservation
    {
        $this->expireDueHolds((int) $customer->id);

        $reservation = Reservation::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('customer_id', $customer->id)
            ->whereKey($reservationId)
            ->firstOrFail();
        $this->loadDetails(new Collection([$reservation]));

        return $reservation;
    }

    public function cancel(User $customer, int $reservationId): bool
    {
        return DB::transaction(function () use ($customer, $reservationId): bool {
            $reservation = Reservation::query()
                ->withoutGlobalScope(TenantScope::class)
                ->where('customer_id', $customer->id)
                ->whereKey($reservationId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($reservation->status !== 'pending_payment') {
                throw ValidationException::withMessages([
                    'reservation' => 'Reservasi ini tidak dapat dibatalkan pada status saat ini.',
                ]);
            }

            $now = CarbonImmutable::now(config('app.timezone'));
            if ($reservation->hold_expires_at && $reservation->hold_expires_at->lessThanOrEqualTo($now)) {
                $reservation->update(['status' => 'expired']);
                AuditLog::query()->create([
                    'tenant_id' => $reservation->tenant_id,
                    'user_id' => $customer->id,
                    'action' => 'reservation.status_changed',
                    'entity_type' => Reservation::class,
                    'entity_id' => $reservation->id,
                    'metadata' => [
                        'reservation_code' => $reservation->reservation_code,
                        'from_status' => 'pending_payment',
                        'to_status' => 'expired',
                        'reason' => 'payment_hold_expired',
                    ],
                ]);
                $this->payments->expirePaymentForReservation(
                    (int) $reservation->tenant_id,
                    (int) $reservation->id,
                    (int) $customer->id,
                );

                return false;
            }

            if ($reservation->start_datetime->lessThanOrEqualTo($now)) {
                throw ValidationException::withMessages([
                    'reservation' => 'Reservasi tidak dapat dibatalkan karena masa penahanan slot telah berakhir atau waktu bermain sudah dimulai.',
                ]);
            }

            $reservation->update(['status' => 'cancelled_by_customer']);
            AuditLog::query()->create([
                'tenant_id' => $reservation->tenant_id,
                'user_id' => $customer->id,
                'action' => 'reservation.status_changed',
                'entity_type' => Reservation::class,
                'entity_id' => $reservation->id,
                'metadata' => [
                    'reservation_code' => $reservation->reservation_code,
                    'from_status' => 'pending_payment',
                    'to_status' => 'cancelled_by_customer',
                    'reason' => 'customer_cancelled',
                ],
            ]);
            $this->notifications->reservationCancelled($reservation);
            $this->payments->expirePaymentForReservation(
                (int) $reservation->tenant_id,
                (int) $reservation->id,
                (int) $customer->id,
                'reservation_cancelled',
            );

            return true;
        });
    }

    private function expireDueHolds(int $customerId): void
    {
        $this->payments->expireDueForCustomer($customerId);
    }

    private function loadDetails(Collection $reservations): void
    {
        if ($reservations->isEmpty()) {
            return;
        }

        $details = ReservationDetail::query()
            ->withoutGlobalScope(TenantScope::class)
            ->whereIn('reservation_id', $reservations->pluck('id'))
            ->get()
            ->groupBy('reservation_id');
        $fields = Field::query()
            ->withoutGlobalScope(TenantScope::class)
            ->withTrashed()
            ->whereIn('id', $details->flatten()->pluck('field_id')->unique())
            ->get();
        $venues = Venue::query()
            ->withoutGlobalScope(TenantScope::class)
            ->whereIn('id', $fields->pluck('venue_id')->unique())
            ->get()
            ->keyBy('id');
        $sports = Sport::query()
            ->whereIn('id', $fields->pluck('sport_id')->unique())
            ->get()
            ->keyBy('id');
        $tenants = Tenant::query()
            ->whereIn('id', $fields->pluck('tenant_id')->unique())
            ->get()
            ->keyBy('id');
        $fieldsById = $fields->keyBy('id');
        $photos = FieldPhoto::query()
            ->withoutGlobalScope(TenantScope::class)
            ->whereIn('field_id', $fields->pluck('id'))
            ->orderBy('sort_order')
            ->get()
            ->groupBy('field_id');

        foreach ($fields as $field) {
            $field->setRelation('venue', $venues->get($field->venue_id));
            $field->setRelation('sport', $sports->get($field->sport_id));
            $field->setRelation('tenant', $tenants->get($field->tenant_id));
            $field->setRelation('photos', $photos->get($field->id, new Collection));
        }

        foreach ($reservations as $reservation) {
            $reservationDetails = $details->get($reservation->id, new Collection);
            foreach ($reservationDetails as $detail) {
                $detail->setRelation('field', $fieldsById->get($detail->field_id));
            }
            $reservation->setRelation('details', $reservationDetails);
        }
    }

    private function loadPayments(User $customer, Collection $reservations): void
    {
        if ($reservations->isEmpty()) {
            return;
        }

        $payments = Payment::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('customer_id', $customer->id)
            ->whereIn('reservation_id', $reservations->pluck('id'))
            ->latest('created_at')
            ->get()
            ->groupBy('reservation_id');

        foreach ($reservations as $reservation) {
            $reservation->setRelation('payments', $payments->get($reservation->id, new Collection));
        }
    }
}
