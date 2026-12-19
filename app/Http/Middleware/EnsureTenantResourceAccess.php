<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\CustomerTenantService;
use App\Support\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantResourceAccess
{
    public function __construct(private readonly CustomerTenantService $customerTenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->route('tenant');
        $user = $request->user();

        if (! $tenant instanceof Tenant || ! $user || $user->status !== 'active') {
            abort(404);
        }

        abort_unless($tenant->status === 'active', 404);
        $allowed = $user->isSuperAdmin()
            || ($user->hasRole('tenant-admin') && (int) $tenant->id === (int) $user->tenant_id)
            || $this->customerTenants->belongsToTenant($user, (int) $tenant->id);

        abort_unless($allowed, 404);
        $request->attributes->set('tenant', $tenant);
        app(CurrentTenant::class)->set($tenant);

        return $next($request);
    }
}
