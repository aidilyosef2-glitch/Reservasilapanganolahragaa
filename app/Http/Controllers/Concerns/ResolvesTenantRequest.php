<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Tenant;
use Illuminate\Http\Request;

trait ResolvesTenantRequest
{
    protected function tenantFromRequest(Request $request): Tenant
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless(
            $tenant instanceof Tenant
                && (int) $tenant->id === (int) $request->user()->tenant_id
                && $request->user()->hasRole('tenant-admin'),
            404
        );

        return $tenant;
    }
}
