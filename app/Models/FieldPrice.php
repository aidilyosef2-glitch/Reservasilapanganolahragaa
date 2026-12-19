<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldPrice extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'field_id',
        'pricing_type',
        'day_of_week',
        'start_time',
        'end_time',
        'price',
        'valid_from',
        'valid_until',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'price' => 'decimal:2'];
    }

    public function field(): BelongsTo
    {
        return $this->belongsTo(Field::class);
    }
}
