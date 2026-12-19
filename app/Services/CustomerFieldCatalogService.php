<?php

namespace App\Services;

use App\Models\Facility;
use App\Models\Field;
use App\Models\FieldPhoto;
use App\Models\FieldPrice;
use App\Models\Scopes\TenantScope;
use App\Models\Sport;
use App\Models\Tenant;
use App\Models\Venue;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CustomerFieldCatalogService
{
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $fields = $this->publicFields()
            ->when($filters['q'] ?? null, function ($query, string $search): void {
                $query->where(function ($matches) use ($search): void {
                    $matches->where('fields.name', 'like', '%'.$search.'%')
                        ->orWhere('venues.name', 'like', '%'.$search.'%')
                        ->orWhere('tenants.name', 'like', '%'.$search.'%')
                        ->orWhere('sports.name', 'like', '%'.$search.'%');
                });
            })
            ->when($filters['tenant_id'] ?? null, fn ($query, int $tenantId) => $query->where('fields.tenant_id', $tenantId))
            ->when($filters['sport_id'] ?? null, fn ($query, int $sportId) => $query->where('fields.sport_id', $sportId))
            ->when(isset($filters['minimum_price']) || isset($filters['maximum_price']), function ($query) use ($filters): void {
                $query->whereExists(function ($prices) use ($filters): void {
                    $prices->selectRaw('1')
                        ->from('field_prices')
                        ->whereColumn('field_prices.field_id', 'fields.id')
                        ->whereColumn('field_prices.tenant_id', 'fields.tenant_id')
                        ->where('field_prices.is_active', true)
                        ->when(
                            isset($filters['minimum_price']),
                            fn ($prices) => $prices->where('field_prices.price', '>=', $filters['minimum_price']),
                        )
                        ->when(
                            isset($filters['maximum_price']),
                            fn ($prices) => $prices->where('field_prices.price', '<=', $filters['maximum_price']),
                        );
                });
            })
            ->orderBy('venues.name')
            ->orderBy('fields.name')
            ->paginate(12)
            ->withQueryString();

        $this->loadRelations($fields->getCollection());

        return $fields;
    }

    public function findPublic(int $fieldId): Field
    {
        $field = $this->publicFields()
            ->where('fields.id', $fieldId)
            ->firstOrFail();
        $this->loadRelations(new Collection([$field]));

        return $field;
    }

    public function tenants(): Collection
    {
        return Tenant::query()
            ->where('status', 'active')
            ->whereExists(function ($fields): void {
                $fields->selectRaw('1')
                    ->from('fields')
                    ->join('venues', function ($venues): void {
                        $venues->on('venues.id', '=', 'fields.venue_id')
                            ->on('venues.tenant_id', '=', 'fields.tenant_id')
                            ->where('venues.status', 'active');
                    })
                    ->whereColumn('fields.tenant_id', 'tenants.id')
                    ->whereNull('fields.deleted_at')
                    ->whereIn('fields.status', ['available', 'active']);
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function sports(): Collection
    {
        return Sport::query()
            ->where('is_active', true)
            ->where(function ($query): void {
                $query->whereNull('tenant_id')
                    ->orWhereExists(function ($fields): void {
                        $fields->selectRaw('1')
                            ->from('fields')
                            ->join('venues', function ($venues): void {
                                $venues->on('venues.id', '=', 'fields.venue_id')
                                    ->on('venues.tenant_id', '=', 'fields.tenant_id')
                                    ->where('venues.status', 'active');
                            })
                            ->join('tenants', 'tenants.id', '=', 'fields.tenant_id')
                            ->whereColumn('fields.sport_id', 'sports.id')
                            ->whereColumn('fields.tenant_id', 'sports.tenant_id')
                            ->where('tenants.status', 'active')
                            ->whereNull('fields.deleted_at')
                            ->whereIn('fields.status', ['available', 'active']);
                    });
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    private function publicFields()
    {
        return Field::query()
            ->withoutGlobalScope(TenantScope::class)
            ->select('fields.*')
            ->join('venues', function ($venues): void {
                $venues->on('venues.id', '=', 'fields.venue_id')
                    ->on('venues.tenant_id', '=', 'fields.tenant_id')
                    ->where('venues.status', 'active');
            })
            ->join('tenants', function ($tenants): void {
                $tenants->on('tenants.id', '=', 'fields.tenant_id')
                    ->where('tenants.status', 'active');
            })
            ->join('sports', function ($sports): void {
                $sports->on('sports.id', '=', 'fields.sport_id')
                    ->where('sports.is_active', true)
                    ->where(function ($scope): void {
                        $scope->whereNull('sports.tenant_id')
                            ->orWhereColumn('sports.tenant_id', 'fields.tenant_id');
                    });
            })
            ->whereIn('fields.status', ['available', 'active']);
    }

    private function loadRelations(Collection $fields): void
    {
        if ($fields->isEmpty()) {
            return;
        }

        $fieldIds = $fields->pluck('id');
        $venueIds = $fields->pluck('venue_id')->unique();
        $tenantIds = $fields->pluck('tenant_id')->unique();
        $sportIds = $fields->pluck('sport_id')->unique();

        $venues = Venue::query()
            ->withoutGlobalScope(TenantScope::class)
            ->whereIn('id', $venueIds)
            ->get()
            ->keyBy('id');
        $tenants = Tenant::query()->whereIn('id', $tenantIds)->get()->keyBy('id');
        $sports = Sport::query()->whereIn('id', $sportIds)->get()->keyBy('id');
        $photos = FieldPhoto::query()
            ->withoutGlobalScope(TenantScope::class)
            ->whereIn('field_id', $fieldIds)
            ->orderBy('sort_order')
            ->get()
            ->groupBy('field_id');
        $prices = FieldPrice::query()
            ->withoutGlobalScope(TenantScope::class)
            ->whereIn('field_id', $fieldIds)
            ->where('is_active', true)
            ->get()
            ->groupBy('field_id');
        $facilityRows = DB::table('facility_field')
            ->join('facilities', function ($join): void {
                $join->on('facilities.id', '=', 'facility_field.facility_id')
                    ->on('facilities.tenant_id', '=', 'facility_field.tenant_id')
                    ->where('facilities.is_active', true);
            })
            ->whereIn('facility_field.field_id', $fieldIds)
            ->select('facility_field.field_id', 'facilities.*')
            ->get()
            ->groupBy('field_id');

        foreach ($fields as $field) {
            $field->setRelation('venue', $venues->get($field->venue_id));
            $field->setRelation('tenant', $tenants->get($field->tenant_id));
            $field->setRelation('sport', $sports->get($field->sport_id));
            $field->setRelation('photos', $photos->get($field->id, new Collection));
            $field->setRelation('prices', $prices->get($field->id, new Collection));
            $field->setRelation('facilities', $facilityRows->get($field->id, collect())
                ->map(fn ($facility) => new Facility((array) $facility))
                ->values());
        }
    }
}
