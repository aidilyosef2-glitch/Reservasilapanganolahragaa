<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TenantProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $tenant = $this->authorizedTenant($request);

        return view('dashboards.tenant-profile-edit', [
            'tenant' => $tenant,
            'notificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $tenant = $this->authorizedTenant($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:2000'],
            'logo_url' => ['nullable', 'url', 'max:255'],
        ]);

        DB::transaction(function () use ($request, $tenant, $validated): void {
            $tenant->update($validated);
            AuditLog::query()->create([
                'tenant_id' => $tenant->id,
                'user_id' => $request->user()->id,
                'action' => 'tenant.profile.updated',
                'entity_type' => 'tenant',
                'entity_id' => $tenant->id,
                'ip_address' => $request->ip(),
            ]);
        });

        return redirect()->route('tenant.profile.edit')->with('status', 'Profil tempat olahraga berhasil diperbarui.');
    }

    private function authorizedTenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless(
            $tenant instanceof Tenant
                && (int) $tenant->id === (int) $request->user()->tenant_id
                && $request->user()->hasRole('tenant-admin')
                && $request->user()->hasPermission('profile.update'),
            404
        );

        return $tenant;
    }
}
