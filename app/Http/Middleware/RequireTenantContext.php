<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->tenant_id && $user->hasRole('tenant-admin'), 403);

        $tenant = Tenant::query()
            ->whereKey($user->tenant_id)
            ->where('status', 'active')
            ->firstOrFail();

        $request->attributes->set('tenant', $tenant);
        app(CurrentTenant::class)->set($tenant);

        return $next($request);
    }
}
