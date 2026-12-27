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

    /** Why we may keep these addresses. Bought or collected ones are not an option. */
    public const BASES = [
        'asked' => 'They asked to hear from us',
        'contact' => 'They are existing contacts (for example authors, reviewers or subscribers)',
        'personal' => 'We know them personally',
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
