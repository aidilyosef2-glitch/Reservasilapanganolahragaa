<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ReservationNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $title,
        private readonly string $message,
        private readonly string $kind,
        private readonly int $tenantId,
        private readonly ?int $reservationId = null,
        private readonly ?int $paymentId = null,
        private readonly ?string $dedupeKey = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'title' => $this->title,
            'message' => $this->message,
            'kind' => $this->kind,
            'reservation_id' => $this->reservationId,
            'payment_id' => $this->paymentId,
            'dedupe_key' => $this->dedupeKey,
        ];
    }
}
