<?php

namespace App\Policies;

use App\Models\Reservation;
use App\Models\Review;
use App\Models\User;
use App\Policies\Concerns\ManagesTenantResources;

class ReviewPolicy
{
    use ManagesTenantResources;

    public function viewAny(User $user): bool
    {
        return $this->canViewTenantResources($user);
    }

    public function view(User $user, Review $review): bool
    {
        return $this->isActiveSuperAdmin($user)
            || ($user->hasRole('customer')
                && (int) $review->customer_id === (int) $user->id
                && $this->canCustomerAccessTenant($user, (int) $review->tenant_id))
            || $this->canManageTenant($user, $review->tenant_id);
    }

    public function create(User $user, Reservation $reservation): bool
    {
        return $user->status === 'active'
            && $user->hasRole('customer')
            && (int) $reservation->customer_id === (int) $user->id
            && $reservation->status === 'completed'
            && $this->canCustomerAccessTenant($user, (int) $reservation->tenant_id);
    }

    public function update(User $user, Review $review): bool
    {
        return $this->isActiveSuperAdmin($user) || $this->canManageTenant($user, $review->tenant_id);
    }

    public function delete(User $user, Review $review): bool
    {
        return $this->update($user, $review);
    }
}
