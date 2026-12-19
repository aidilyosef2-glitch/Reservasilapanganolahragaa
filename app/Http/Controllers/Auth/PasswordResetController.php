<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\TenantPasswordResetNotification;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function requestForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'tenant_slug' => ['nullable', 'string', 'max:150'],
        ]);

        $tenant = null;
        if ($request->filled('tenant_slug')) {
            $tenant = Tenant::query()
                ->where('slug', Str::lower($validated['tenant_slug']))
                ->where('status', 'active')
                ->first();
        }

        $userQuery = User::query()
            ->where('email', Str::lower($validated['email']))
            ->where('status', 'active')
            ->where(function ($query) use ($tenant) {
                if ($tenant) {
                    $query->where('tenant_id', $tenant->id)
                        ->orWhere(function ($customer) use ($tenant) {
                            $customer->whereNull('tenant_id')
                                ->whereHas('roles', fn ($roles) => $roles->where('name', 'customer'))
                                ->whereHas('tenants', fn ($tenants) => $tenants->whereKey($tenant->id));
                        });
                } else {
                    $query->whereNull('tenant_id');
                }
            });

        $user = (! $request->filled('tenant_slug') || $tenant) ? $userQuery->first() : null;

        if ($user) {
            $token = Str::random(64);
            $tenantScope = $tenant?->id;

            DB::table('tenant_password_reset_tokens')
                ->where('email', $user->email)
                ->when($tenantScope === null, fn ($query) => $query->whereNull('tenant_id'))
                ->when($tenantScope !== null, fn ($query) => $query->where('tenant_id', $tenantScope))
                ->delete();

            DB::table('tenant_password_reset_tokens')->insert([
                'tenant_id' => $tenantScope,
                'email' => $user->email,
                'token' => Hash::make($token),
                'expires_at' => now()->addMinutes(60),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $user->notify(new TenantPasswordResetNotification($token, $tenant?->slug));
        }

        return back()->with('status', 'Jika akun tersedia, instruksi reset password akan dikirim melalui email.');
    }

    public function resetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email', ''),
            'tenantSlug' => $request->query('tenant', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:150'],
            'tenant_slug' => ['nullable', 'string', 'max:150'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $tenant = null;
        if ($request->filled('tenant_slug')) {
            $tenant = Tenant::query()
                ->where('slug', Str::lower($validated['tenant_slug']))
                ->where('status', 'active')
                ->first();
            if (! $tenant) {
                return back()->withErrors(['email' => 'Tautan reset tidak valid atau kedaluwarsa.']);
            }
        }

        $reset = DB::transaction(function () use ($validated, $tenant): bool {
            $tokenQuery = DB::table('tenant_password_reset_tokens')
                ->where('email', Str::lower($validated['email']))
                ->when($tenant, fn ($query) => $query->where('tenant_id', $tenant->id))
                ->when(! $tenant, fn ($query) => $query->whereNull('tenant_id'))
                ->lockForUpdate();
            $record = $tokenQuery->first();

            if (! $record || Carbon::parse($record->expires_at)->isPast() || ! Hash::check($validated['token'], $record->token)) {
                return false;
            }

            $user = User::query()
                ->where('email', Str::lower($validated['email']))
                ->where('status', 'active')
                ->where(function ($query) use ($tenant) {
                    if ($tenant) {
                        $query->where('tenant_id', $tenant->id)
                            ->orWhere(function ($customer) use ($tenant) {
                                $customer->whereNull('tenant_id')
                                    ->whereHas('roles', fn ($roles) => $roles->where('name', 'customer'))
                                    ->whereHas('tenants', fn ($tenants) => $tenants->whereKey($tenant->id));
                            });
                    } else {
                        $query->whereNull('tenant_id');
                    }
                })
                ->lockForUpdate()
                ->first();

            if (! $user) {
                return false;
            }

            $user->forceFill([
                'password' => $validated['password'],
                'remember_token' => Str::random(60),
            ])->save();
            $tokenQuery->delete();

            return true;
        });

        if (! $reset) {
            return back()->withErrors(['email' => 'Tautan reset tidak valid atau kedaluwarsa.']);
        }

        return redirect()->route('login')->with('status', 'Password berhasil diperbarui. Silakan login.');
    }
}
