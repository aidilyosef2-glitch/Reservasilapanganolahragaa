<?php

namespace App\Console\Commands;

use App\Models\Reservation;
use App\Services\ReservationNotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendReservationReminders extends Command
{
    protected $signature = 'reservations:send-reminders';

    protected $description = 'Send internal reminders for confirmed reservations starting in about 24 hours';

    public function handle(ReservationNotificationService $notifications): int
    {
        $now = CarbonImmutable::now(config('app.timezone'));
        $windowEnd = $now->addDay();
        $windowStart = $windowEnd->subMinute();
        $sent = 0;

        Reservation::query()
            ->withoutGlobalScopes()
            ->where('status', 'confirmed')
            ->whereBetween('start_datetime', [$windowStart, $windowEnd])
            ->orderBy('id')
            ->chunkById(100, function ($reservations) use ($notifications, &$sent): void {
                foreach ($reservations as $candidate) {
                    $sent += DB::transaction(function () use ($candidate, $notifications): int {
                        $reservation = Reservation::query()
                            ->withoutGlobalScopes()
                            ->whereKey($candidate->id)
                            ->lockForUpdate()
                            ->with('customer')
                            ->first();

                        if (! $reservation || $reservation->status !== 'confirmed') {
                            return 0;
                        }

                        $before = $reservation->customer
                            ->notifications()
                            ->where('data->dedupe_key', 'reservation-reminder:'.$reservation->id)
                            ->exists();
                        if ($before) {
                            return 0;
                        }

                        $notifications->reservationReminder($reservation);

                        return 1;
                    }, 3);
                }
            });

        $this->info("Sent {$sent} reservation reminder(s).");

        return self::SUCCESS;
    }
}
