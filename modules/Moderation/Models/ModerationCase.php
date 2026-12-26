<?php

namespace Modules\Moderation\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * Everything reported about one member until staff decide. New reports join
 * the open case; after a decision, a new report opens a new case.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $status
 * @property bool $is_urgent
 * @property string|null $outcome
 * @property string|null $reason
 * @property string|null $member_note
 * @property string|null $internal_note
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $lifted_at
 * @property Carbon $created_at
 * @property-read User $user
 * @property-read User|null $decider
 * @property-read ModerationAppeal|null $appeal
 */
class ModerationCase extends Model
{
    use HasPublicUlid;

    public const OUTCOMES = ['none' => 'No action', 'warn' => 'Warning', 'hide' => 'Profile hidden', 'suspend' => 'Account suspended'];

    protected $fillable = ['user_id'];

    protected $attributes = ['status' => 'open', 'is_urgent' => false];

    protected function casts(): array
    {
        return ['is_urgent' => 'boolean', 'decided_at' => 'datetime', 'lifted_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** @return HasMany<ContentReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(ContentReport::class, 'case_id')->orderBy('id');
    }

    /** @return HasOne<ModerationAppeal, $this> */
    public function appeal(): HasOne
    {
        return $this->hasOne(ModerationAppeal::class, 'case_id');
    }

    /** The member was warned, hidden or suspended, and staff have not taken it back. */
    public function stands(): bool
    {
        return $this->status === 'closed' && $this->outcome !== 'none' && $this->lifted_at === null;
    }

    /**
     * Staff never see that there is a case about themselves.
     *
     * @param  Builder<self>  $query
     */
    public function scopeFor(Builder $query, User $staff): void
    {
        $query->where('user_id', '!=', $staff->id);
    }
}
