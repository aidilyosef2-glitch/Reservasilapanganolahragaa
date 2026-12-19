<?php

namespace App\Services;

use App\Models\Field;
use App\Models\AuditLog;
use App\Models\Reservation;
use App\Models\ReservationDetail;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReservationBookingService
{
    public function __construct(
        private readonly TenantFieldScheduleService $schedules,
        private readonly ReservationPricingService $pricing,
        private readonly CustomerTenantService $customerTenants,
        private readonly ReservationPaymentService $payments,
        private readonly ReservationNotificationService $notifications,
    ) {}

    public function create(
        User $customer,
        int $fieldId,
        string $date,
        string $startTime,
        int $durationMinutes,
        ?string $customerNote,
    ): Reservation {
        $minimum = (int) config('reservations.minimum_duration_minutes', 5);
        $maximum = (int) config('reservations.maximum_duration_minutes', 20);
        $step = (int) config('reservations.duration_step_minutes', 5);

        if (
            $durationMinutes < $minimum
            || $durationMinutes > $maximum
            || $durationMinutes % $step !== 0
        ) {
            throw ValidationException::withMessages([
                'duration_minutes' => "Durasi pemesanan harus antara {$minimum} dan {$maximum} menit dengan kelipatan {$step} menit.",
            ]);
        }

        $field = Field::query()
            ->withoutGlobalScope(TenantScope::class)
            ->whereKey($fieldId)
            ->firstOrFail();
        Gate::forUser($customer)->authorize('book', $field);

        $tenantId = (int) $field->tenant_id;
        $startsAt = CarbonImmutable::createFromFormat(
            '!Y-m-d H:i',
            $date.' '.$startTime,
            config('app.timezone'),
        );
        if ($startsAt->lessThanOrEqualTo(CarbonImmutable::now(config('app.timezone')))) {
            throw ValidationException::withMessages([
                'start_time' => 'Waktu mulai harus berada di masa depan.',
            ]);
        }
        $endsAt = $startsAt->addMinutes($durationMinutes);

        return DB::transaction(function () use (
            $customer,
            $fieldId,
            $tenantId,
            $startsAt,
            $endsAt,
            $durationMinutes,
            $customerNote,
        ): Reservation {
            $lockedField = Field::query()
                ->forTenant($tenantId)
                ->whereKey($fieldId)
                ->lockForUpdate()
                ->firstOrFail();
            Gate::forUser($customer)->authorize('book', $lockedField);

            if (! $this->schedules->isAvailable($tenantId, $fieldId, $startsAt, $endsAt)) {
                throw ValidationException::withMessages([
                    'start_time' => 'Slot tersebut sudah tidak tersedia. Pilih waktu lain.',
                ]);
            }

            $quote = $this->pricing->quote($lockedField, $startsAt, $endsAt);
            $tenant = Tenant::query()->whereKey($tenantId)->firstOrFail();
            $this->customerTenants->join($customer, $tenant);

            $reservation = Reservation::query()->create([
                'tenant_id' => $tenantId,
                'customer_id' => $customer->id,
                'reservation_code' => $this->uniqueCode($tenantId),
                'status' => 'pending_payment',
                'start_datetime' => $startsAt,
                'end_datetime' => $endsAt,
                'hold_expires_at' => CarbonImmutable::now(config('app.timezone'))
                    ->addMinutes((int) config('reservations.payment_hold_minutes', 15)),
                'customer_note' => $customerNote,
                'total_amount' => $quote['total'],
            ]);

            AuditLog::query()->create([
                'tenant_id' => $tenantId,
                'user_id' => $customer->id,
                'action' => 'reservation.status_changed',
                'entity_type' => Reservation::class,
                'entity_id' => $reservation->id,
                'metadata' => [
                    'reservation_code' => $reservation->reservation_code,
                    'from_status' => null,
                    'to_status' => 'pending_payment',
                    'reason' => 'reservation_created',
                ],
            ]);

            ReservationDetail::query()->create([
                'tenant_id' => $tenantId,
                'reservation_id' => $reservation->id,
                'field_id' => $fieldId,
                'start_datetime' => $startsAt,
                'end_datetime' => $endsAt,
                'duration_minutes' => $durationMinutes,
                'unit_price' => $quote['unit_price'],
                'subtotal' => $quote['subtotal'],
                'pricing_snapshot' => $quote,
            ]);

            $this->payments->createUnpaid($reservation);
            $this->notifications->reservationCreated($reservation);

            return Reservation::query()
                ->forTenant($tenantId)
                ->with([
                    'customer',
                    'details' => fn ($query) => $query->forTenant($tenantId)
                        ->with(['field' => fn ($fields) => $fields->forTenant($tenantId)]),
                ])
                ->findOrFail($reservation->id);
        }, 3);
    }

    private function uniqueCode(int $tenantId): string
    {
        do {
            $code = 'RSV-'.strtoupper(Str::random(12));
        } while (Reservation::query()
            ->forTenant($tenantId)
            ->where('reservation_code', $code)
            ->exists());

        return $code;
    }
}
