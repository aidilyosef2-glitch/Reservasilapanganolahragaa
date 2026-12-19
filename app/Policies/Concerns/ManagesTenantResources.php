<?php

namespace App\Policies\Concerns;

use App\Models\Tenant;
use App\Models\User;
use App\Support\CurrentTenant;

trait ManagesTenantResources
{
    protected function canViewTenantResources(User $user): bool
    {
        if ($user->status !== 'active') {
            return false;
        }

        if ($this->isActiveSuperAdmin($user) || $this->canManageTenant($user, $user->tenant_id)) {
            return true;
        }

        $tenantId = app(CurrentTenant::class)->id();

        return $tenantId !== null && $this->canCustomerAccessTenant($user, $tenantId);
    }

    protected function canCustomerAccessTenant(User $user, int $tenantId): bool
    {
        return $user->status === 'active'
            && $user->hasRole('customer')
            && app(CurrentTenant::class)->id() === $tenantId
            && $user->tenants()->whereKey($tenantId)->exists()
            && Tenant::query()->whereKey($tenantId)->where('status', 'active')->exists();
    }

    protected function canManageTenant(User $user, ?int $tenantId): bool
    {
        return $user->status === 'active'
            && $tenantId !== null
            && $user->hasRole('tenant-admin')
            && (int) $user->tenant_id === $tenantId
            && Tenant::query()->whereKey($tenantId)->where('status', 'active')->exists();
    }

    protected function isActiveSuperAdmin(User $user): bool
    {
        return $user->status === 'active' && $user->isSuperAdmin();
    }
}
