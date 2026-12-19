<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenantRequest;
use App\Models\AuditLog;
use App\Models\Field;
use App\Models\Sport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TenantSportController extends Controller
{
    use ResolvesTenantRequest;

    public function index(Request $request): View
    {
        $tenant = $this->tenantFromRequest($request);
        Gate::authorize('viewAny', Sport::class);
        $tenantId = (int) $tenant->id;
        $sports = Sport::query()
            ->where(fn ($query) => $query->whereNull('tenant_id')->orWhere('tenant_id', $tenantId))
            ->orderBy('tenant_id')
            ->orderBy('name')
            ->get();
        $fieldCounts = Field::withTrashed()
            ->forTenant($tenantId)
            ->selectRaw('sport_id, COUNT(*) as total')
            ->groupBy('sport_id')
            ->pluck('total', 'sport_id');

        return view('tenant.fields.sports', [
            'tenant' => $tenant,
            'sports' => $sports,
            'fieldCounts' => $fieldCounts,
            'notificationCount' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->tenantFromRequest($request);
        Gate::authorize('create', Sport::class);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('sports', 'name')],
        ]);
        $sport = DB::transaction(function () use ($validated, $tenant, $request): Sport {
            $sport = Sport::query()->create([
                'tenant_id' => $tenant->id,
                'name' => $validated['name'],
                'slug' => $this->uniqueSlug($validated['name']),
                'is_active' => true,
            ]);
            $this->recordActivity($request, $tenant->id, $sport, 'sport.created');

            return $sport;
        });

        return redirect()->route('tenant.sports.index')->with('status', "Kategori {$sport->name} berhasil ditambahkan.");
    }

    public function update(Request $request, int $sport): RedirectResponse
    {
        $tenant = $this->tenantFromRequest($request);
        $record = $this->tenantSport((int) $tenant->id, $sport);
        Gate::authorize('update', $record);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('sports', 'name')->ignore($record->id)],
        ]);

        DB::transaction(function () use ($request, $tenant, $record, $validated): void {
            $record->update([
                'name' => $validated['name'],
                'slug' => $this->uniqueSlug($validated['name'], $record),
            ]);
            $this->recordActivity($request, $tenant->id, $record, 'sport.updated');
        });

        return redirect()->route('tenant.sports.index')->with('status', 'Kategori olahraga berhasil diperbarui.');
    }

    public function updateStatus(Request $request, int $sport): RedirectResponse
    {
        $tenant = $this->tenantFromRequest($request);
        $record = $this->tenantSport((int) $tenant->id, $sport);
        Gate::authorize('update', $record);
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);

        DB::transaction(function () use ($request, $tenant, $record, $validated): void {
            $record->update(['is_active' => (bool) $validated['is_active']]);
            $this->recordActivity($request, $tenant->id, $record, 'sport.status_updated', [
                'is_active' => (bool) $validated['is_active'],
            ]);
        });

        return redirect()->route('tenant.sports.index')->with('status', 'Status kategori olahraga berhasil diperbarui.');
    }

    private function tenantSport(int $tenantId, int $sportId): Sport
    {
        return Sport::query()->where('tenant_id', $tenantId)->whereKey($sportId)->firstOrFail();
    }

    private function uniqueSlug(string $name, ?Sport $ignore = null): string
    {
        $base = Str::slug($name) ?: 'olahraga';
        $slug = $base;
        $suffix = 2;

        while (Sport::query()
            ->where('slug', $slug)
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id))
            ->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    private function recordActivity(Request $request, int $tenantId, Sport $sport, string $action, array $metadata = []): void
    {
        AuditLog::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => Sport::class,
            'entity_id' => $sport->id,
            'metadata' => $metadata,
            'ip_address' => $request->ip(),
        ]);
    }
}
