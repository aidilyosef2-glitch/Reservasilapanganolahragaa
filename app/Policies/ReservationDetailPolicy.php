<?php

namespace App\Policies;

use App\Models\Reservation;
use App\Models\ReservationDetail;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use App\Policies\Concerns\ManagesTenantResources;

class ReservationDetailPolicy
{
    use ManagesTenantResources;

    public function viewAny(User $user): bool
    {
        return $this->canViewTenantResources($user);
    }

    public function view(User $user, ReservationDetail $detail): bool
    {
        if ($this->isActiveSuperAdmin($user) || $this->canManageTenant($user, $detail->tenant_id)) {
            return true;
        }

        return $user->status === 'active'
            && Reservation::query()
                ->withoutGlobalScope(TenantScope::class)
                ->forTenant((int) $detail->tenant_id)
                ->whereKey($detail->reservation_id)
                ->where('customer_id', $user->id)
                ->exists();
    }

    public function create(User $user, Reservation $reservation): bool
    {
        return $this->isActiveSuperAdmin($user)
            || $this->canManageTenant($user, $reservation->tenant_id)
            || ($user->hasRole('customer')
                && (int) $reservation->customer_id === (int) $user->id
                && $this->canCustomerAccessTenant($user, (int) $reservation->tenant_id));
    }

    public function update(User $user, ReservationDetail $detail): bool
    {
        return $this->isActiveSuperAdmin($user) || $this->canManageTenant($user, $detail->tenant_id);
    }

    public function delete(User $user, ReservationDetail $detail): bool
    {
        return $this->update($user, $detail);
    }
}
