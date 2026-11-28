<?php

namespace Modules\Shared\Concerns;

use Illuminate\Support\Str;

/**
 * Adds a public-safe `ulid` column alongside the internal numeric primary key.
 * URLs, API payloads and route bindings use the ULID; sequential IDs stay internal.
 */
trait HasPublicUlid
{
    public static function bootHasPublicUlid(): void
    {
        static::creating(function ($model): void {
            if (empty($model->ulid)) {
                $model->ulid = (string) Str::ulid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }
}
