<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Venue extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'name',
        'slug',
        'address',
        'phone',
        'email',
        'logo_url',
        'description',
        'status',
    ];

    public function fields(): HasMany
    {
        return $this->hasMany(Field::class);
    }
}
