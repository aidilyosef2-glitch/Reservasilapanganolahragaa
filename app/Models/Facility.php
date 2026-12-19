<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Facility extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function fields(): BelongsToMany
    {
        return $this->belongsToMany(Field::class, 'facility_field')
            ->withPivot('tenant_id')
            ->wherePivot('tenant_id', $this->tenant_id)
            ->withTimestamps();
    }
}
