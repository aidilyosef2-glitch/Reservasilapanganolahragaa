<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || $user->status !== 'active'
            || ! collect($roles)->contains(fn (string $role) => $user->hasRole($role))) {
            abort(403);
        }

        return $next($request);
    }
}
