<?php

namespace App\Http\Controllers;

use App\Services\CustomerFieldCatalogService;
use App\Services\ReservationBookingService;
use App\Services\ReservationPricingService;
use App\Services\TenantFieldScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerFieldController extends Controller
{
    public function index(Request $request, CustomerFieldCatalogService $catalog): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'tenant_id' => ['nullable', 'integer', 'min:1'],
            'sport_id' => ['nullable', 'integer', 'min:1'],
            'minimum_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'maximum_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
        ]);
        if (
            isset($filters['minimum_price'], $filters['maximum_price'])
            && (float) $filters['minimum_price'] > (float) $filters['maximum_price']
        ) {
            throw ValidationException::withMessages([
                'maximum_price' => 'Harga maksimum harus sama dengan atau lebih besar dari harga minimum.',
            ]);
        }

        return view('customer.fields.index', [
            'fields' => $catalog->paginate($filters),
            'sports' => $catalog->sports(),
            'tenants' => $catalog->tenants(),
            'filters' => [
                'q' => $filters['q'] ?? '',
                'tenant_id' => $filters['tenant_id'] ?? '',
                'sport_id' => $filters['sport_id'] ?? '',
                'minimum_price' => $filters['minimum_price'] ?? '',
                'maximum_price' => $filters['maximum_price'] ?? '',
            ],
        ]);
    }

    public function show(int $field, CustomerFieldCatalogService $catalog): View
    {
        $record = $catalog->findPublic($field);
        Gate::authorize('view', $record);

        return view('customer.fields.show', [
            'field' => $record,
            'minimumDuration' => (int) config('reservations.minimum_duration_minutes'),
            'maximumDuration' => (int) config('reservations.maximum_duration_minutes'),
            'durationStep' => (int) config('reservations.duration_step_minutes'),
        ]);
    }

    public function availability(
        Request $request,
        int $field,
        CustomerFieldCatalogService $catalog,
        TenantFieldScheduleService $schedules,
    ): JsonResponse {
        $record = $catalog->findPublic($field);
        Gate::authorize('book', $record);
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'duration_minutes' => [
                'required',
                'integer',
                'min:'.config('reservations.minimum_duration_minutes'),
                'max:'.config('reservations.maximum_duration_minutes'),
            ],
        ]);
        $duration = (int) $validated['duration_minutes'];
        $step = (int) config('reservations.duration_step_minutes');
        if ($duration % $step !== 0) {
            throw ValidationException::withMessages([
                'duration_minutes' => "Durasi harus menggunakan kelipatan {$step} menit.",
            ]);
        }

        $date = CarbonImmutable::createFromFormat(
            '!Y-m-d',
            $validated['date'],
            config('app.timezone'),
        );

        return response()->json([
            'date' => $date->format('Y-m-d'),
            'duration_minutes' => $duration,
            'times' => $schedules->availableStartTimes(
                (int) $record->tenant_id,
                (int) $record->id,
                $date,
                $duration,
                $step,
            ),
        ]);
    }

    public function quote(
        Request $request,
        int $field,
        CustomerFieldCatalogService $catalog,
        TenantFieldScheduleService $schedules,
        ReservationPricingService $pricing,
    ): JsonResponse {
        $record = $catalog->findPublic($field);
        Gate::authorize('book', $record);
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i'],
            'duration_minutes' => [
                'required',
                'integer',
                'min:'.config('reservations.minimum_duration_minutes'),
                'max:'.config('reservations.maximum_duration_minutes'),
            ],
        ]);
        $duration = (int) $validated['duration_minutes'];
        $step = (int) config('reservations.duration_step_minutes');
        if ($duration % $step !== 0) {
            throw ValidationException::withMessages([
                'duration_minutes' => "Durasi harus menggunakan kelipatan {$step} menit.",
            ]);
        }

        $startsAt = CarbonImmutable::createFromFormat(
            '!Y-m-d H:i',
            $validated['date'].' '.$validated['start_time'],
            config('app.timezone'),
        );
        $endsAt = $startsAt->addMinutes($duration);
        if ($startsAt->lessThanOrEqualTo(CarbonImmutable::now(config('app.timezone')))) {
            throw ValidationException::withMessages(['start_time' => 'Waktu mulai harus berada di masa depan.']);
        }
        if (! $schedules->isAvailable((int) $record->tenant_id, (int) $record->id, $startsAt, $endsAt)) {
            throw ValidationException::withMessages([
                'start_time' => 'Slot tersebut sudah tidak tersedia. Pilih waktu lain.',
            ]);
        }

        return response()->json($pricing->quote($record, $startsAt, $endsAt));
    }

    public function store(
        Request $request,
        int $field,
        CustomerFieldCatalogService $catalog,
        ReservationBookingService $bookings,
    ): RedirectResponse {
        $record = $catalog->findPublic($field);
        Gate::authorize('book', $record);
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i'],
            'duration_minutes' => [
                'required',
                'integer',
                'min:'.config('reservations.minimum_duration_minutes'),
                'max:'.config('reservations.maximum_duration_minutes'),
            ],
            'customer_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $duration = (int) $validated['duration_minutes'];
        $step = (int) config('reservations.duration_step_minutes');
        if ($duration % $step !== 0) {
            throw ValidationException::withMessages([
                'duration_minutes' => "Durasi harus menggunakan kelipatan {$step} menit.",
            ]);
        }

        $reservation = $bookings->create(
            $request->user(),
            (int) $record->id,
            $validated['date'],
            $validated['start_time'],
            $duration,
            $validated['customer_note'] ?? null,
        );

        return redirect()
            ->route('customer.reservations.show', $reservation)
            ->with(
                'status',
                'Reservasi berhasil dibuat dan tagihan telah disiapkan. Slot ditahan selama '
                    .config('reservations.payment_hold_minutes').' menit; lanjutkan pembayaran dari detail reservasi.',
            );
    }
}
