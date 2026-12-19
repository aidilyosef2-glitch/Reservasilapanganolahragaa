<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CustomerTenantService
{
    public function join(User $customer, Tenant $tenant): void
    {
        if (
            $customer->status !== 'active'
            || ! $customer->hasRole('customer')
            || $tenant->status !== 'active'
        ) {
            throw new AccessDeniedHttpException('Akun tidak dapat bergabung dengan tenant ini.');
        }

        DB::transaction(function () use ($customer, $tenant): void {
            $customer->tenants()->syncWithoutDetaching([$tenant->id]);
        });
    }

    public function belongsToTenant(User $customer, int $tenantId): bool
    {
        return $customer->hasRole('customer')
            && $customer->tenants()->whereKey($tenantId)->exists();
    }
}
