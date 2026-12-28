<?php

namespace Modules\Leads\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;

/**
 * One batch of leads, so that staff can see where people came from and undo it.
 *
 * @property int $id
 * @property string $ulid
 * @property string $label
 * @property string $method
 * @property string $basis
 * @property string|null $reason
 * @property array<string, int> $counts
 * @property Carbon $created_at
 * @property-read User|null $addedBy
 */
class LeadImport extends Model
{
    use HasUlids;

    public const ASKED = 'asked';

    /** Contacts of another business of the founder. The privacy policy says so, and leaves out Europe. */
    public const RELATED = 'related';

    /** Shown when staff left the source empty. */
    public const NO_SOURCE = 'Source not noted';

    /** Why we may keep these addresses. The privacy policy names both reasons. */
    public const BASES = [self::ASKED => 'They asked to hear from us', self::RELATED => 'Contacts of a business with the same founder'];

    /** Names of reasons that are no longer accepted, for older imports. Nobody in them is invited. */
    public const FORMER_BASES = ['contact' => 'Existing contacts (no longer accepted)', 'personal' => 'Personal contacts (no longer accepted)'];

    /** Words in a source that show the people did not ask. */
    public const REFUSED_SOURCE = '/scrap|crawl|harvest|bought|purchas/i';

    /** EU and EEA, the United Kingdom and Switzerland: their rules need consent first. */
    public const EUROPE = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
        'IS', 'LI', 'NO', 'GB', 'CH',
    ];

    protected $fillable = ['label', 'method', 'basis', 'reason', 'counts', 'added_by'];

    protected function casts(): array
    {
        return ['counts' => 'array'];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return BelongsTo<User, $this> */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }
}
