<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ScheduleBlock extends Model
{
    use BelongsToTenant;

    public const TYPE_CLOSURE = 'closure';

    public const TYPE_MAINTENANCE = 'maintenance';

    protected $fillable = [
        'tenant_id',
        'type',
        'reason',
        'starts_at',
        'ends_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function fields(): BelongsToMany
    {
        return $this->belongsToMany(Field::class, 'schedule_block_fields')
            ->withPivot('tenant_id')
            ->wherePivot('tenant_id', $this->tenant_id)
            ->withTrashed()
            ->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
