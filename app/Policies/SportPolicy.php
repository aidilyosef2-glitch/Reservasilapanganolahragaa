<?php

namespace App\Policies;

use App\Models\Sport;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\Concerns\ManagesTenantResources;
use App\Support\CurrentTenant;

class SportPolicy
{
    use ManagesTenantResources;

    public function viewAny(User $user): bool
    {
        $tenantId = app(CurrentTenant::class)->id();

        return $tenantId !== null
            && $user->status === 'active'
            && $user->hasRole('tenant-admin')
            && (int) $user->tenant_id === $tenantId
            && Tenant::query()->whereKey($tenantId)->where('status', 'active')->exists();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Sport $sport): bool
    {
        return $sport->is_active
            && $this->viewAny($user)
            && ($sport->tenant_id === null || (int) $sport->tenant_id === (int) $user->tenant_id);
    }

    public function update(User $user, Sport $sport): bool
    {
        return $sport->tenant_id !== null
            && $this->canManageTenant($user, (int) $sport->tenant_id);
    }

    public function delete(User $user, Sport $sport): bool
    {
        return $this->update($user, $sport);
    }
}
