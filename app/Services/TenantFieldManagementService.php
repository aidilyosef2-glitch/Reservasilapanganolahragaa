<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Facility;
use App\Models\Field;
use App\Models\FieldPhoto;
use App\Models\FieldPrice;
use App\Models\Sport;
use App\Models\Tenant;
use App\Models\Venue;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class TenantFieldManagementService
{
    public function fields(int $tenantId, ?string $search, ?int $sportId, ?string $status): LengthAwarePaginator
    {
        return Field::query()
            ->forTenant($tenantId)
            ->with([
                'sport',
                'photos',
                'prices' => fn (Relation $query) => $query->forTenant($tenantId)->where('is_active', true),
                'facilities' => fn (Relation $query) => $query->where('facilities.tenant_id', $tenantId),
            ])
            ->when($search, function (Builder $query, string $value): void {
                $query->where(function (Builder $fields) use ($value): void {
                    $fields->where('name', 'like', '%'.$value.'%')
                        ->orWhere('description', 'like', '%'.$value.'%');
                });
            })
            ->when($sportId, fn (Builder $query, int $value) => $query->where('sport_id', $value))
            ->when($status, fn (Builder $query, string $value) => $query->where('status', $value))
            ->latest()
            ->paginate(12)
            ->withQueryString();
    }

    public function findField(int $tenantId, int $fieldId): Field
    {
        return Field::query()
            ->forTenant($tenantId)
            ->with([
                'sport',
                'photos',
                'prices' => fn (Relation $query) => $query->forTenant($tenantId)->orderBy('pricing_type')->orderBy('start_time'),
                'facilities' => fn (Relation $query) => $query->where('facilities.tenant_id', $tenantId),
            ])
            ->whereKey($fieldId)
            ->firstOrFail();
    }

    public function sports(int $tenantId, ?int $selectedSportId = null): Collection
    {
        return Sport::query()
            ->where(function (Builder $query) use ($tenantId): void {
                $query->whereNull('tenant_id')->orWhere('tenant_id', $tenantId);
            })
            ->where(function (Builder $query) use ($selectedSportId): void {
                $query->where('is_active', true);
                if ($selectedSportId !== null) {
                    $query->orWhereKey($selectedSportId);
                }
            })
            ->orderBy('name')
            ->get();
    }

    public function facilities(int $tenantId, ?Field $field = null): Collection
    {
        $selectedIds = $field?->facilities->pluck('id')->all() ?? [];

        return Facility::query()
            ->forTenant($tenantId)
            ->where(function (Builder $query) use ($selectedIds): void {
                $query->where('is_active', true);
                if ($selectedIds !== []) {
                    $query->orWhereIn('id', $selectedIds);
                }
            })
            ->orderBy('name')
            ->get();
    }

    public function save(
        Tenant $tenant,
        ?Field $field,
        array $data,
        array $uploads,
        array $removedPhotoIds,
        int $userId,
        ?string $ipAddress,
    ): Field {
        $tenantId = (int) $tenant->id;
        $storedPaths = [];
        $committed = false;
        $removedPaths = [];

        try {
            foreach ($uploads as $upload) {
                if (! $upload instanceof UploadedFile) {
                    continue;
                }

                $path = $upload->store("tenant-fields/{$tenantId}", 'public');
                if (! is_string($path) || $path === '') {
                    throw new RuntimeException('Foto lapangan gagal disimpan ke storage.');
                }
                $storedPaths[] = $path;
            }

            [$field, $removedPaths] = DB::transaction(function () use (
                $tenant,
                $tenantId,
                $field,
                $data,
                $removedPhotoIds,
                $storedPaths,
                $userId,
                $ipAddress,
            ): array {
                $removedPaths = [];
                $venue = $this->defaultVenue($tenant);
                $attributes = [
                    'tenant_id' => $tenantId,
                    'venue_id' => $venue->id,
                    'sport_id' => $data['sport_id'],
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'surface_type' => $data['surface_type'] ?? null,
                    'capacity' => $data['capacity'] ?? null,
                    'dimensions' => $data['dimensions'] ?? null,
                    'status' => $data['status'],
                ];

                if ($field) {
                    $field->update($attributes);
                } else {
                    $field = Field::query()->create($attributes);
                }

                $this->syncFacilities($field, $tenantId, $data['facility_ids'] ?? []);
                $this->syncPriceRules($field, $tenantId, $data['price_rules']);

                if ($removedPhotoIds !== []) {
                    $photos = FieldPhoto::query()
                        ->forTenant($tenantId)
                        ->where('field_id', $field->id)
                        ->whereIn('id', $removedPhotoIds)
                        ->get();
                    abort_unless($photos->count() === count($removedPhotoIds), 404);
                    $removedPaths = $photos->pluck('path')->all();
                    FieldPhoto::query()
                        ->forTenant($tenantId)
                        ->where('field_id', $field->id)
                        ->whereIn('id', $removedPhotoIds)
                        ->delete();
                }

                $sortOrder = (int) FieldPhoto::query()
                    ->forTenant($tenantId)
                    ->where('field_id', $field->id)
                    ->max('sort_order');
                foreach ($storedPaths as $path) {
                    FieldPhoto::query()->create([
                        'tenant_id' => $tenantId,
                        'field_id' => $field->id,
                        'path' => $path,
                        'alt_text' => $field->name,
                        'sort_order' => ++$sortOrder,
                    ]);
                }

                $this->recordActivity($tenantId, $userId, $field, $ipAddress, $field->wasRecentlyCreated ? 'field.created' : 'field.updated');

                return [$field, $removedPaths];
            });
            $committed = true;
        } finally {
            if (! $committed && $storedPaths !== []) {
                if (! Storage::disk('public')->delete($storedPaths)) {
                    throw new RuntimeException('Penyimpanan foto tidak dapat dibersihkan setelah perubahan lapangan gagal.');
                }
            }
        }

        if ($removedPaths !== [] && ! Storage::disk('public')->delete($removedPaths)) {
            throw new RuntimeException('Sebagian foto lapangan tidak dapat dihapus dari storage.');
        }

        return $field->fresh(['sport', 'prices', 'photos', 'facilities']);
    }

    public function archive(Tenant $tenant, Field $field, int $userId, ?string $ipAddress): void
    {
        DB::transaction(function () use ($tenant, $field, $userId, $ipAddress): void {
            $field->delete();
            $this->recordActivity((int) $tenant->id, $userId, $field, $ipAddress, 'field.archived');
        });
    }

    public function updateStatus(Tenant $tenant, Field $field, string $status, int $userId, ?string $ipAddress): void
    {
        DB::transaction(function () use ($tenant, $field, $status, $userId, $ipAddress): void {
            $field->update(['status' => $status]);
            $this->recordActivity((int) $tenant->id, $userId, $field, $ipAddress, 'field.status_updated', [
                'status' => $status,
            ]);
        });
    }

    public function deletePhoto(Tenant $tenant, Field $field, int $photoId): void
    {
        $photo = FieldPhoto::query()
            ->forTenant((int) $tenant->id)
            ->where('field_id', $field->id)
            ->whereKey($photoId)
            ->firstOrFail();

        DB::transaction(fn () => $photo->delete());
        if (! Storage::disk('public')->delete($photo->path)) {
            throw new RuntimeException('Foto lapangan gagal dihapus dari storage.');
        }
    }

    private function defaultVenue(Tenant $tenant): Venue
    {
        $venue = Venue::query()->forTenant((int) $tenant->id)->first();
        if ($venue) {
            return $venue;
        }

        return Venue::query()->create([
            'tenant_id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'address' => $tenant->address ?: 'Alamat belum diatur',
            'phone' => $tenant->phone,
            'email' => $tenant->email,
            'logo_url' => $tenant->logo_url,
            'status' => 'active',
        ]);
    }

    private function syncFacilities(Field $field, int $tenantId, array $facilityIds): void
    {
        DB::table('facility_field')
            ->where('tenant_id', $tenantId)
            ->where('field_id', $field->id)
            ->delete();

        $timestamp = now();
        foreach (array_unique(array_map('intval', $facilityIds)) as $facilityId) {
            DB::table('facility_field')->insert([
                'tenant_id' => $tenantId,
                'field_id' => $field->id,
                'facility_id' => $facilityId,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }
    }

    private function syncPriceRules(Field $field, int $tenantId, array $rules): void
    {
        $existing = FieldPrice::query()->forTenant($tenantId)->where('field_id', $field->id)->get()->keyBy('id');
        $keptIds = [];

        foreach ($rules as $rule) {
            $priceId = isset($rule['id']) && $rule['id'] !== '' ? (int) $rule['id'] : null;
            $attributes = [
                'tenant_id' => $tenantId,
                'field_id' => $field->id,
                'pricing_type' => $rule['pricing_type'],
                'day_of_week' => ($rule['day_of_week'] ?? '') === '' ? null : (int) $rule['day_of_week'],
                'start_time' => $rule['start_time'],
                'end_time' => $rule['end_time'],
                'price' => $rule['price'],
                'valid_from' => $rule['valid_from'] ?? null,
                'valid_until' => $rule['valid_until'] ?? null,
                'is_active' => isset($rule['is_active']) ? (bool) $rule['is_active'] : true,
            ];

            if ($priceId !== null) {
                abort_unless($existing->has($priceId), 404);
                $existing->get($priceId)->update($attributes);
                $keptIds[] = $priceId;
            } else {
                FieldPrice::query()->create($attributes);
            }
        }

        $existing->except($keptIds)->each(fn (FieldPrice $price) => $price->update(['is_active' => false]));
    }

    private function recordActivity(
        int $tenantId,
        int $userId,
        Field $field,
        ?string $ipAddress,
        string $action,
        array $metadata = [],
    ): void {
        AuditLog::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'action' => $action,
            'entity_type' => Field::class,
            'entity_id' => $field->id,
            'metadata' => $metadata,
            'ip_address' => $ipAddress,
        ]);
    }
}
