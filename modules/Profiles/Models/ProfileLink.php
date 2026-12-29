<?php

namespace Modules\Profiles\Models;

use Illuminate\Support\Carbon;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Profiles\Actions\OrcidConnection;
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
 * @property Carbon|null $verified_at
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
                    'value_hash' => hash('sha256', $link->value), 'status' => $link->isHeldByAnother() ? 'disputed' : 'self_reported', 'source' => 'member',
                    'verified_at' => null, 'verified_by' => null, 'exclusive_key' => null,
                ]);
            }
        });
        static::updated(function (self $link): void {
            if ($link->type === 'orcid' && $link->getOriginal('status') === 'verified' && $link->status !== 'verified') {
                app(OrcidConnection::class)->ended($link, $link->getOriginal('value'));
            }
        });
        static::deleted(function (self $link): void {
            if ($link->type === 'orcid' && $link->status === 'verified') {
                app(OrcidConnection::class)->ended($link, $link->value);
            }
        });
    }

    /** Back to what the member says. */
    public function unprove(): void
    {
        $this->forceFill(['status' => 'self_reported', 'source' => 'member', 'verified_at' => null, 'verified_by' => null, 'exclusive_key' => null])->save();
    }

    /** Signing in with ORCID depends on this entry as it is stored. */
    public function opensAccount(): bool
    {
        return $this->getOriginal('type') === 'orcid' && $this->getOriginal('status') === 'verified';
    }

    public function isHidden(): bool
    {
        return in_array($this->status, LinkedIdentifier::HIDDEN, true);
    }

    private function isHeldByAnother(): bool
    {
        $key = IdentifierTypes::person()->exclusiveKey($this->type, $this->value);

        return $key !== null && LinkedIdentifier::query()->where('exclusive_key', $key)->where('user_id', '!=', $this->user_id)->exists();
    }
}
