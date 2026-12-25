<?php

namespace Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * A reference to a person or organization in another registry (PRD 6.5).
 * `imported` means the page itself was made from the registry's record. It
 * says nothing about who controls the page, so it never shows a verified mark.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $organization_id
 * @property string $type
 * @property string $value
 * @property string $status
 * @property string|null $exclusive_key
 */
class LinkedIdentifier extends Model
{
    use HasPublicUlid;

    protected $fillable = ['user_id', 'organization_id', 'type', 'value', 'label', 'sort_order', 'status', 'visibility', 'source', 'verified_at', 'verified_by', 'exclusive_key'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $identifier): void {
            $identifier->setAttribute('value_hash', hash('sha256', $identifier->value));
        });
    }

    public static function exclusiveKey(string $type, string $value): string
    {
        return $type.':'.$value;
    }

    /** Who holds this identifier, or null when it is free. */
    public static function holderOf(string $type, string $value): ?self
    {
        return self::query()->where('exclusive_key', self::exclusiveKey($type, $value))->first();
    }
}
