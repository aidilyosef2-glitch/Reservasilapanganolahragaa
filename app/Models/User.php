<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'password',
        'status',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)
            ->withPivot('tenant_id', 'assigned_at');
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'customer_tenants')
            ->withTimestamps();
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'customer_id');
    }

    public function notifications(): MorphMany
    {
        return $this->morphMany(DatabaseNotification::class, 'notifiable')->latest();
    }

    public function hasRole(string $role): bool
    {
        $query = $this->roles()->where('name', $role);

        return $this->tenant_id === null
            ? $query->wherePivotNull('tenant_id')->exists()
            : $query->wherePivot('tenant_id', $this->tenant_id)->exists();
    }

    public function hasPermission(string $permission): bool
    {
        $roles = $this->roles();
        $this->tenant_id === null
            ? $roles->wherePivotNull('tenant_id')
            : $roles->wherePivot('tenant_id', $this->tenant_id);

        return $roles
            ->whereHas('permissions', fn ($query) => $query->where('name', $permission))
            ->exists();
    }

    public function isSuperAdmin(): bool
    {
        return $this->tenant_id === null && $this->hasRole('super-admin');
    }

    public function dashboardRoute(): ?string
    {
        return match (true) {
            $this->isSuperAdmin() => 'super-admin.dashboard',
            $this->tenant_id !== null && $this->hasRole('tenant-admin') => 'tenant.dashboard',
            $this->tenant_id === null && $this->hasRole('customer') => 'customer.dashboard',
            default => null,
        };
    }
}
