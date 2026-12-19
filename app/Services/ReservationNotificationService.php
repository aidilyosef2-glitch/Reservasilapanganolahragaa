<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\ReservationNotification;

class ReservationNotificationService
{
    public function reservationCreated(Reservation $reservation): void
    {
        $reservation->customer->notify(new ReservationNotification(
            'Reservasi berhasil dibuat',
            'Reservasi '.$reservation->reservation_code.' menunggu pembayaran.',
            'reservation_created',
            (int) $reservation->tenant_id,
            (int) $reservation->id,
        ));

        $this->notifyTenantAdmins(
            (int) $reservation->tenant_id,
            new ReservationNotification(
                'Reservasi baru',
                'Reservasi '.$reservation->reservation_code.' dibuat oleh pelanggan.',
                'reservation_created',
                (int) $reservation->tenant_id,
                (int) $reservation->id,
            ),
        );
    }

    public function paymentSubmitted(Payment $payment): void
    {
        $reservation = $payment->reservation;
        $message = $payment->status === 'cash_due'
            ? 'Pelanggan memilih pembayaran tunai untuk reservasi '.$reservation->reservation_code.'.'
            : 'Bukti pembayaran untuk reservasi '.$reservation->reservation_code.' menunggu verifikasi.';

        $this->notifyTenantAdmins(
            (int) $payment->tenant_id,
            new ReservationNotification(
                'Pembayaran perlu ditindaklanjuti',
                $message,
                'payment_submitted',
                (int) $payment->tenant_id,
                (int) $reservation->id,
                (int) $payment->id,
            ),
        );
    }

    public function paymentVerified(Payment $payment): void
    {
        $payment->customer->notify(new ReservationNotification(
            'Pembayaran terverifikasi',
            'Pembayaran untuk reservasi '.$payment->reservation->reservation_code.' telah dikonfirmasi.',
            'payment_verified',
            (int) $payment->tenant_id,
            (int) $payment->reservation_id,
            (int) $payment->id,
        ));
    }

    public function paymentRejected(Payment $payment): void
    {
        $payment->customer->notify(new ReservationNotification(
            'Pembayaran ditolak',
            'Pembayaran untuk reservasi '.$payment->reservation->reservation_code.' ditolak. Silakan periksa detail transaksi.',
            'payment_rejected',
            (int) $payment->tenant_id,
            (int) $payment->reservation_id,
            (int) $payment->id,
        ));
    }

    public function reservationCancelled(Reservation $reservation): void
    {
        $this->notifyTenantAdmins(
            (int) $reservation->tenant_id,
            new ReservationNotification(
                'Reservasi dibatalkan',
                'Reservasi '.$reservation->reservation_code.' dibatalkan oleh pelanggan.',
                'reservation_cancelled',
                (int) $reservation->tenant_id,
                (int) $reservation->id,
            ),
        );
    }

    public function reservationReminder(Reservation $reservation): void
    {
        $customer = $reservation->customer;
        $dedupeKey = 'reservation-reminder:'.$reservation->id;

        if ($customer->notifications()->where('data->dedupe_key', $dedupeKey)->exists()) {
            return;
        }

        $customer->notify(new ReservationNotification(
            'Pengingat jadwal bermain',
            'Reservasi '.$reservation->reservation_code.' akan dimulai dalam sekitar 24 jam.',
            'reservation_reminder',
            (int) $reservation->tenant_id,
            (int) $reservation->id,
            dedupeKey: $dedupeKey,
        ));
    }

    private function notifyTenantAdmins(int $tenantId, ReservationNotification $notification): void
    {
        $admins = Tenant::query()
            ->findOrFail($tenantId)
            ->admins()
            ->get()
            ->filter(fn (User $admin): bool => $admin->hasRole('tenant-admin'));

        foreach ($admins as $admin) {
            $admin->notify($notification);
        }
    }
}
