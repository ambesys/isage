<?php

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;

class UserConsent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'consent_type', 'document_version', 'granted', 'ip_hash'];

    protected function casts(): array
    {
        return ['granted' => 'boolean'];
    }

    public static function record(int $userId, string $type, bool $granted, ?string $version = null): self
    {
        $ip = request()->ip();

        return static::query()->create([
            'user_id' => $userId,
            'consent_type' => $type,
            'document_version' => $version,
            'granted' => $granted,
            'ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
        ]);
    }
}
