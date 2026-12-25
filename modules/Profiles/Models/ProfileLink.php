<?php

namespace Modules\Profiles\Models;

use Modules\Shared\Enums\Visibility;

/**
 * A member's own linked identifier (PRD 6.5). Shares its table with those of
 * organizations; always reached through user_id.
 *
 * @property string $type
 * @property string $value
 * @property string|null $label
 * @property string $status
 * @property Visibility $visibility
 */
class ProfileLink extends ProfileItem
{
    protected $table = 'linked_identifiers';

    protected $hidden = ['value_hash', 'exclusive_key', 'verified_by'];

    protected $attributes = ['source' => 'member', 'status' => 'self_reported', 'visibility' => 'public'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'visibility' => Visibility::class];
    }

    protected static function booted(): void
    {
        static::saving(function (self $link): void {
            if ($link->isDirty(['type', 'value'])) {
                // A changed identifier is a new statement by the member; no earlier check covers it.
                $link->forceFill([
                    'value_hash' => hash('sha256', $link->value), 'status' => 'self_reported', 'source' => 'member',
                    'verified_at' => null, 'verified_by' => null, 'exclusive_key' => null,
                ]);
            }
        });
    }
}
