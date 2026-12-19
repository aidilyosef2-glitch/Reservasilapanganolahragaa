<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Services\CustomerTenantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request, CustomerTenantService $customerTenants): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'password' => ['required', 'string'],
            'tenant_slug' => ['nullable', 'string', 'max:150'],
        ]);

        $key = Str::transliterate(Str::lower($credentials['email']).'|'.($credentials['tenant_slug'] ?? '').'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak percobaan login. Coba kembali dalam '.RateLimiter::availableIn($key).' detik.',
            ]);
        }

        $tenant = null;
        if ($request->filled('tenant_slug')) {
            $tenant = Tenant::query()
                ->where('slug', $request->string('tenant_slug')->lower())
                ->where('status', 'active')
                ->first();

            if (! $tenant) {
                RateLimiter::hit($key, 60);
                throw ValidationException::withMessages(['email' => 'Email, password, atau tenant tidak cocok.']);
            }
        }

        $attempt = Auth::attempt([
            'email' => Str::lower($credentials['email']),
            'password' => $credentials['password'],
            'status' => 'active',
        ], $request->boolean('remember'));

        if (! $attempt || ! $request->user()->dashboardRoute()) {
            Auth::logout();
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Email, password, atau tenant tidak cocok.']);
        }

        $user = $request->user();
        $validTenantLogin = match (true) {
            $user->isSuperAdmin() => true,
            $user->hasRole('tenant-admin') => $tenant !== null && (int) $user->tenant_id === (int) $tenant->id,
            $user->hasRole('customer') => $user->tenant_id === null,
            default => false,
        };

        if (! $validTenantLogin) {
            Auth::logout();
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Email, password, atau tenant tidak cocok.']);
        }

        if ($user->hasRole('customer') && $tenant) {
            $customerTenants->join($user, $tenant);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        if ($tenant) {
            $request->session()->put('current_tenant_id', $tenant->id);
        } else {
            $request->session()->forget('current_tenant_id');
        }
        AuditLog::query()->create([
            'tenant_id' => $tenant?->id ?? $user->tenant_id,
            'user_id' => $user->id,
            'action' => 'auth.login',
            'entity_type' => 'user',
            'entity_id' => $user->id,
            'ip_address' => $request->ip(),
        ]);

        return redirect()->intended(route($user->dashboardRoute()));
    }

    public function destroy(Request $request): RedirectResponse
    {
        AuditLog::query()->create([
            'tenant_id' => $request->user()->tenant_id,
            'user_id' => $request->user()->id,
            'action' => 'auth.logout',
            'entity_type' => 'user',
            'entity_id' => $request->user()->id,
            'ip_address' => $request->ip(),
        ]);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Anda telah keluar.');
    }
}
