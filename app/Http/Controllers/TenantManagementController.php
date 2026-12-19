<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TenantManagementController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'slug' => Str::lower(trim((string) $request->input('slug'))),
        ]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'alpha_dash', 'max:150', Rule::unique('tenants', 'slug')],
            'address' => ['nullable', 'string', 'max:2000'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'logo_url' => ['nullable', 'url', 'max:255'],
        ]);

        $tenant = DB::transaction(function () use ($validated, $request): Tenant {
            $tenant = Tenant::query()->create([
                ...$validated,
                'slug' => Str::lower($validated['slug']),
                'status' => 'active',
            ]);

            $this->recordActivity($request, $tenant, 'tenant.created');

            return $tenant;
        });

        return redirect()->route('super-admin.tenants.show', $tenant)
            ->with('status', "Tenant {$tenant->name} berhasil dibuat. Tambahkan Admin Tenant dari halaman detail.");
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $request->merge([
            'slug' => Str::lower(trim((string) $request->input('slug'))),
        ]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'alpha_dash', 'max:150', Rule::unique('tenants', 'slug')->ignore($tenant->id)],
            'address' => ['nullable', 'string', 'max:2000'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'logo_url' => ['nullable', 'url', 'max:255'],
        ]);

        DB::transaction(function () use ($tenant, $validated, $request): void {
            $tenant->update([
                ...$validated,
                'slug' => Str::lower($validated['slug']),
            ]);
            $this->recordActivity($request, $tenant, 'tenant.updated');
        });

        return redirect()->route('super-admin.tenants.show', $tenant)->with('status', 'Informasi tenant diperbarui.');
    }

    public function updateStatus(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive', 'suspended'])],
        ]);

        DB::transaction(function () use ($tenant, $validated, $request): void {
            $tenant->update(['status' => $validated['status']]);
            $this->recordActivity($request, $tenant, 'tenant.status_updated', [
                'status' => $validated['status'],
            ]);
        });

        return redirect()->route('super-admin.tenants.show', $tenant)->with('status', 'Status tenant diperbarui.');
    }

    public function storeAdmin(Request $request, Tenant $tenant): RedirectResponse
    {
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $tenantAdmin = Role::query()->where('name', 'tenant-admin')->firstOrFail();
        $admin = DB::transaction(function () use ($validated, $tenant, $tenantAdmin, $request): User {
            $admin = $tenant->users()->create([
                'name' => $validated['name'],
                'email' => Str::lower($validated['email']),
                'password' => $validated['password'],
                'status' => 'active',
            ]);
            $admin->roles()->attach($tenantAdmin->id, ['tenant_id' => $tenant->id]);
            $this->recordActivity($request, $tenant, 'tenant_admin.created', [
                'admin_user_id' => $admin->id,
            ]);

            return $admin;
        });

        $admin->sendEmailVerificationNotification();

        return redirect()->route('super-admin.tenants.show', $tenant)->with('status', 'Admin Tenant berhasil ditambahkan.');
    }

    public function updateAdmin(Request $request, Tenant $tenant, User $user): RedirectResponse
    {
        $this->assertAssignedAdmin($tenant, $user);
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $emailChanged = Str::lower($user->email) !== Str::lower($validated['email']);
        DB::transaction(function () use ($tenant, $user, $validated, $emailChanged, $request): void {
            $user->name = $validated['name'];
            $user->email = Str::lower($validated['email']);
            if ($emailChanged) {
                $user->email_verified_at = null;
            }
            $user->save();
            $this->recordActivity($request, $tenant, 'tenant_admin.updated', [
                'admin_user_id' => $user->id,
            ]);
        });

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return redirect()->route('super-admin.tenants.show', $tenant)->with('status', 'Informasi Admin Tenant diperbarui.');
    }

    public function updateAdminStatus(Request $request, Tenant $tenant, User $user): RedirectResponse
    {
        $this->assertAssignedAdmin($tenant, $user);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        DB::transaction(function () use ($tenant, $user, $validated, $request): void {
            $user->update(['status' => $validated['status']]);
            $this->recordActivity($request, $tenant, 'tenant_admin.status_updated', [
                'admin_user_id' => $user->id,
                'status' => $validated['status'],
            ]);
        });

        return redirect()->route('super-admin.tenants.show', $tenant)->with('status', 'Status Admin Tenant diperbarui.');
    }

    private function assertAssignedAdmin(Tenant $tenant, User $user): void
    {
        abort_unless(
            (int) $user->tenant_id === (int) $tenant->id && $user->hasRole('tenant-admin'),
            404
        );
    }

    private function recordActivity(Request $request, Tenant $tenant, string $action, array $metadata = []): void
    {
        AuditLog::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'tenant',
            'entity_id' => $tenant->id,
            'metadata' => $metadata,
            'ip_address' => $request->ip(),
        ]);
    }
}
