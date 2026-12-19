<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Policies\Concerns\ManagesTenantResources;

class PaymentPolicy
{
    use ManagesTenantResources;

    public function viewAny(User $user): bool
    {
        return $this->canViewTenantResources($user);
    }

    public function view(User $user, Payment $payment): bool
    {
        if ($this->isActiveSuperAdmin($user) || $this->canManageTenant($user, $payment->tenant_id)) {
            return true;
        }

        return $this->canCustomerAccessTenant($user, (int) $payment->tenant_id)
            && $payment->reservation()
                ->where('customer_id', $user->id)
                ->where('tenant_id', $payment->tenant_id)
                ->exists();
    }

    public function create(User $user, Reservation $reservation): bool
    {
        return $this->isActiveSuperAdmin($user)
            || $this->canManageTenant($user, $reservation->tenant_id)
            || ($this->canCustomerAccessTenant($user, (int) $reservation->tenant_id)
                && (int) $reservation->customer_id === (int) $user->id);
    }

    public function update(User $user, Payment $payment): bool
    {
        return $this->isActiveSuperAdmin($user) || $this->canManageTenant($user, $payment->tenant_id);
    }

    public function delete(User $user, Payment $payment): bool
    {
        return $this->isActiveSuperAdmin($user) || $this->canManageTenant($user, $payment->tenant_id);
    }
}
