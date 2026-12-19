<?php

namespace App\Policies;

use App\Models\Reservation;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\Concerns\ManagesTenantResources;

class ReservationPolicy
{
    use ManagesTenantResources;

    public function viewAny(User $user): bool
    {
        return $this->canViewTenantResources($user);
    }

    public function view(User $user, Reservation $reservation): bool
    {
        if ($this->isActiveSuperAdmin($user)) {
            return true;
        }

        if ($user->hasRole('customer')) {
            return $user->status === 'active'
                && (int) $reservation->customer_id === (int) $user->id;
        }

        return $this->canManageTenant($user, $reservation->tenant_id);
    }

    public function create(User $user, Tenant $tenant): bool
    {
        if ($tenant->status !== 'active') {
            return false;
        }

        return $this->isActiveSuperAdmin($user)
            || $this->canManageTenant($user, (int) $tenant->id)
            || ($user->status === 'active' && $user->hasRole('customer'));
    }

    public function update(User $user, Reservation $reservation): bool
    {
        return $user->status === 'active'
            && ! $user->hasRole('customer')
            && ($this->isActiveSuperAdmin($user) || $this->canManageTenant($user, $reservation->tenant_id));
    }

    public function delete(User $user, Reservation $reservation): bool
    {
        return $this->update($user, $reservation);
    }
}
