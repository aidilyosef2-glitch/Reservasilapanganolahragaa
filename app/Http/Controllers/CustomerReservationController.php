<?php

namespace App\Http\Controllers;

use App\Services\CustomerReservationService;
use App\Services\ReservationPaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerReservationController extends Controller
{
    private const STATUSES = [
        'pending_payment',
        'pending_confirmation',
        'confirmed',
        'rejected',
        'cancelled',
        'completed',
        'expired',
    ];

    public function index(Request $request, CustomerReservationService $reservations): View
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'q' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if (
            isset($validated['from'], $validated['to'])
            && $validated['from'] > $validated['to']
        ) {
            throw ValidationException::withMessages([
                'from' => 'Tanggal awal harus sama dengan atau lebih awal dari tanggal akhir.',
            ]);
        }

        $from = isset($validated['from'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $validated['from'], config('app.timezone'))->startOfDay()
            : null;
        $to = isset($validated['to'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $validated['to'], config('app.timezone'))->endOfDay()
            : null;

        return view('customer.reservations.index', [
            'reservations' => $reservations->paginate($request->user(), [
                'status' => $validated['status'] ?? null,
                'q' => trim($validated['q'] ?? ''),
                'from' => $from,
                'to' => $to,
            ]),
            'filters' => [
                'status' => $validated['status'] ?? '',
                'q' => $validated['q'] ?? '',
                'from' => $validated['from'] ?? '',
                'to' => $validated['to'] ?? '',
            ],
            'statuses' => self::STATUSES,
        ]);
    }

    public function show(
        Request $request,
        int $reservation,
        CustomerReservationService $reservations,
        ReservationPaymentService $payments,
    ): View {
        $record = $reservations->findForCustomer($request->user(), $reservation);
        Gate::authorize('view', $record);

        return view('customer.reservations.show', [
            'reservation' => $record,
            'payment' => $payments->latestForCustomer($request->user(), $record->id),
            'statusHistory' => $reservations->statusHistory($record),
        ]);
    }

    public function cancel(
        Request $request,
        int $reservation,
        CustomerReservationService $reservations,
    ): RedirectResponse {
        $cancelled = $reservations->cancel($request->user(), $reservation);

        return redirect()
            ->route('customer.reservations.show', $reservation)
            ->with('status', $cancelled
                ? 'Reservasi berhasil dibatalkan dan slot telah dilepas.'
                : 'Masa penahanan slot telah berakhir. Reservasi ditandai kedaluwarsa.');
    }
}
