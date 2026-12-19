<?php

namespace App\Models;

use Illuminate\Notifications\DatabaseNotification as LaravelDatabaseNotification;

class DatabaseNotification extends LaravelDatabaseNotification
{
    protected static function booted(): void
    {
        static::creating(function (self $notification): void {
            $notification->tenant_id ??= $notification->data['tenant_id'] ?? null;
        });
    }
}
