<?php

namespace App\Policies;

use App\Models\Field;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\Concerns\ManagesTenantResources;
use App\Support\CurrentTenant;
use Illuminate\Database\Eloquent\Model;

class TenantResourcePolicy
{
    use ManagesTenantResources;

    public function viewAny(User $user): bool
    {
        return $this->canViewTenantResources($user);
    }

    public function view(User $user, Model $resource): bool
    {
        if ($this->isActiveSuperAdmin($user)) {
            return true;
        }

        if ($user->hasRole('customer')) {
            $status = $resource->getAttribute('status');
            $isActive = $resource->getAttribute('is_active');
            $parentIsActive = true;

            if (method_exists($resource, 'venue')) {
                $parentIsActive = $resource->venue()->where('status', 'active')->exists();
            } elseif (method_exists($resource, 'field')) {
                $parentIsActive = $resource->field()
                    ->where('status', 'active')
                    ->whereHas('venue', fn ($venues) => $venues->where('status', 'active'))
                    ->exists();
            }

            $isAvailable = $resource instanceof Field
                ? in_array($status, ['available', 'active'], true)
                : ($status === null || $status === 'active');

            $canViewTenantField = $resource instanceof Field
                && $user->status === 'active'
                && Tenant::query()
                    ->whereKey($resource->tenant_id)
                    ->where('status', 'active')
                    ->exists();

            return ($canViewTenantField || $this->canCustomerAccessTenant($user, (int) $resource->tenant_id))
                && $isAvailable
                && ($isActive === null || (bool) $isActive)
                && $parentIsActive;
        }

        return $this->canManageTenant($user, (int) $resource->tenant_id);
    }

    public function create(User $user): bool
    {
        $tenantId = app(CurrentTenant::class)->id();

        return $tenantId !== null
            && ($this->isActiveSuperAdmin($user)
                ? Tenant::query()->whereKey($tenantId)->where('status', 'active')->exists()
                : $this->canManageTenant($user, $tenantId));
    }

    public function update(User $user, Model $resource): bool
    {
        return $this->isActiveSuperAdmin($user) || $this->canManageTenant($user, (int) $resource->tenant_id);
    }

    public function delete(User $user, Model $resource): bool
    {
        return $this->isActiveSuperAdmin($user) || $this->canManageTenant($user, (int) $resource->tenant_id);
    }

    public function book(User $user, Field $field): bool
    {
        return ! $field->trashed()
            && $user->status === 'active'
            && $user->hasRole('customer')
            && in_array($field->status, ['available', 'active'], true)
            && Tenant::query()->whereKey($field->tenant_id)->where('status', 'active')->exists()
            && $field->venue()->where('status', 'active')->exists();
    }
}
