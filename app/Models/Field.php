<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Field extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'venue_id',
        'sport_id',
        'name',
        'description',
        'surface_type',
        'capacity',
        'dimensions',
        'status',
    ];

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class)
            ->withoutGlobalScope(TenantScope::class)
            ->where('venues.tenant_id', $this->tenant_id);
    }

    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class)
            ->withoutGlobalScope(TenantScope::class)
            ->where(function ($query) {
                $query->whereNull('sports.tenant_id')
                    ->orWhere('sports.tenant_id', $this->tenant_id);
            });
    }

    public function prices(): HasMany
    {
        return $this->hasMany(FieldPrice::class)
            ->withoutGlobalScope(TenantScope::class)
            ->where('field_prices.tenant_id', $this->tenant_id);
    }

    public function operatingHours(): HasMany
    {
        return $this->hasMany(OperatingHour::class)
            ->withoutGlobalScope(TenantScope::class)
            ->where('operating_hours.tenant_id', $this->tenant_id);
    }

    public function scheduleBlocks(): BelongsToMany
    {
        return $this->belongsToMany(ScheduleBlock::class, 'schedule_block_fields')
            ->withoutGlobalScope(TenantScope::class)
            ->withPivot('tenant_id')
            ->wherePivot('tenant_id', $this->tenant_id)
            ->where('schedule_blocks.tenant_id', $this->tenant_id)
            ->withTimestamps();
    }

    public function reservationDetails(): HasMany
    {
        return $this->hasMany(ReservationDetail::class)
            ->withoutGlobalScope(TenantScope::class)
            ->where('reservation_details.tenant_id', $this->tenant_id);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(FieldPhoto::class)
            ->withoutGlobalScope(TenantScope::class)
            ->where('field_photos.tenant_id', $this->tenant_id)
            ->orderBy('sort_order');
    }

    public function facilities(): BelongsToMany
    {
        return $this->belongsToMany(Facility::class, 'facility_field')
            ->withoutGlobalScope(TenantScope::class)
            ->withPivot('tenant_id')
            ->wherePivot('tenant_id', $this->tenant_id)
            ->where('facilities.tenant_id', $this->tenant_id)
            ->withTimestamps();
    }
}
