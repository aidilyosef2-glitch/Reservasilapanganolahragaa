<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $notifications = $this->notificationsForUser($request);

        return view('notifications.index', [
            'notifications' => $notifications->paginate(15),
            'unreadCount' => $this->notificationsForUser($request)->whereNull('read_at')->count(),
        ]);
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $record = $this->notificationForUser($request, $notification);
        $record->markAsRead();

        $user = $request->user();
        $data = $record->data;
        $tenantId = $data['tenant_id'] ?? null;

        if ($user->hasRole('tenant-admin')) {
            abort_unless((int) $user->tenant_id === (int) $tenantId, 404);
        }

        if (! empty($data['payment_id'])) {
            if ($user->hasRole('customer')) {
                return redirect()->route('customer.payments.show', (int) $data['payment_id']);
            }
            if ($user->hasRole('tenant-admin')) {
                return redirect()->route('tenant.payments.show', (int) $data['payment_id']);
            }
        }

        if (! empty($data['reservation_id'])) {
            if ($user->hasRole('customer')) {
                return redirect()->route('customer.reservations.show', (int) $data['reservation_id']);
            }
            if ($user->hasRole('tenant-admin')) {
                return redirect()->route('tenant.reservations.show', (int) $data['reservation_id']);
            }
        }

        return redirect()->route('notifications.index');
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        $this->notificationForUser($request, $notification)->markAsRead();

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->notificationsForUser($request)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return redirect()
            ->route('notifications.index')
            ->with('status', 'Semua notifikasi telah ditandai sudah dibaca.');
    }

    private function notificationForUser(Request $request, string $notification): DatabaseNotification
    {
        return $this->notificationsForUser($request)
            ->whereKey($notification)
            ->firstOrFail();
    }

    private function notificationsForUser(Request $request): MorphMany
    {
        $user = $request->user();
        $notifications = $user->notifications();

        if ($user->hasRole('tenant-admin')) {
            $notifications->where('tenant_id', $user->tenant_id);
        }

        return $notifications;
    }
}
