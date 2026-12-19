<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CustomerTenantService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request, CustomerTenantService $customerTenants): RedirectResponse
    {
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'tenant_slug' => ['nullable', 'string', 'max:150'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $tenant = null;
        if (! empty($validated['tenant_slug'])) {
            $tenant = Tenant::query()
                ->where('slug', Str::lower($validated['tenant_slug']))
                ->where('status', 'active')
                ->firstOrFail();
        }

        $request->validate([
            'email' => [Rule::unique('users', 'email')],
        ]);

        $customerRole = Role::query()->where('name', 'customer')->firstOrFail();
        $user = DB::transaction(function () use ($validated, $tenant, $customerRole, $customerTenants): User {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => Str::lower($validated['email']),
                'password' => $validated['password'],
                'status' => 'active',
            ]);
            $user->roles()->attach($customerRole->id, ['tenant_id' => null]);
            if ($tenant) {
                $customerTenants->join($user, $tenant);
            }

            return $user;
        });

        event(new Registered($user));
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice')
            ->with('status', 'Akun dibuat. Periksa email untuk memverifikasi alamat Anda.');
    }
}
