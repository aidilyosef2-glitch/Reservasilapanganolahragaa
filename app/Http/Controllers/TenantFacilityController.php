<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenantRequest;
use App\Models\AuditLog;
use App\Models\Facility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TenantFacilityController extends Controller
{
    use ResolvesTenantRequest;

    public function index(Request $request): View
    {
        $tenant = $this->tenantFromRequest($request);
        Gate::authorize('viewAny', Facility::class);
        $tenantId = (int) $tenant->id;
        $facilities = Facility::query()
            ->forTenant($tenantId)
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();
        $usage = DB::table('facility_field')
            ->where('tenant_id', $tenantId)
            ->selectRaw('facility_id, COUNT(*) as total')
            ->groupBy('facility_id')
            ->pluck('total', 'facility_id');

        return view('tenant.fields.facilities', [
            'tenant' => $tenant,
            'facilities' => $facilities,
            'usage' => $usage,
            'notificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->tenantFromRequest($request);
        Gate::authorize('create', Facility::class);
        $validated = $this->validateFacility($request, (int) $tenant->id);

        $facility = DB::transaction(function () use ($tenant, $request, $validated): Facility {
            $facility = Facility::query()->create([
                'tenant_id' => $tenant->id,
                ...$validated,
                'is_active' => true,
            ]);
            $this->recordActivity($request, (int) $tenant->id, $facility, 'facility.created');

            return $facility;
        });

        return redirect()->route('tenant.facilities.index')->with('status', "Fasilitas {$facility->name} berhasil ditambahkan.");
    }

    public function update(Request $request, int $facility): RedirectResponse
    {
        $tenant = $this->tenantFromRequest($request);
        $record = $this->tenantFacility((int) $tenant->id, $facility);
        Gate::authorize('update', $record);
        $validated = $this->validateFacility($request, (int) $tenant->id, $record);

        DB::transaction(function () use ($tenant, $request, $record, $validated): void {
            $record->update($validated);
            $this->recordActivity($request, (int) $tenant->id, $record, 'facility.updated');
        });

        return redirect()->route('tenant.facilities.index')->with('status', 'Informasi fasilitas berhasil diperbarui.');
    }

    public function updateStatus(Request $request, int $facility): RedirectResponse
    {
        $tenant = $this->tenantFromRequest($request);
        $record = $this->tenantFacility((int) $tenant->id, $facility);
        Gate::authorize('update', $record);
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);

        DB::transaction(function () use ($tenant, $request, $record, $validated): void {
            $record->update(['is_active' => (bool) $validated['is_active']]);
            $this->recordActivity($request, (int) $tenant->id, $record, 'facility.status_updated', [
                'is_active' => (bool) $validated['is_active'],
            ]);
        });

        return redirect()->route('tenant.facilities.index')->with('status', 'Status fasilitas berhasil diperbarui.');
    }

    private function tenantFacility(int $tenantId, int $facilityId): Facility
    {
        return Facility::query()->forTenant($tenantId)->whereKey($facilityId)->firstOrFail();
    }

    private function validateFacility(Request $request, int $tenantId, ?Facility $facility = null): array
    {
        $nameRule = Rule::unique('facilities', 'name')->where('tenant_id', $tenantId);
        if ($facility) {
            $nameRule->ignore($facility->id);
        }

        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                $nameRule,
            ],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function recordActivity(Request $request, int $tenantId, Facility $facility, string $action, array $metadata = []): void
    {
        AuditLog::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => Facility::class,
            'entity_id' => $facility->id,
            'metadata' => $metadata,
            'ip_address' => $request->ip(),
        ]);
    }
}
