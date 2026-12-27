<?php

namespace Modules\Networking\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * A member's answer to a collaboration request. Only the two of them see it.
 *
 * @property int $id
 * @property string $ulid
 * @property int $collaboration_request_id
 * @property int $user_id
 * @property string $message
 * @property string $status
 * @property Carbon $adult_confirmed_at
 * @property Carbon|null $answered_at
 * @property Carbon $created_at
 * @property-read CollaborationRequest $post
 * @property-read User $sender
 * @property-read IndividualProfile|null $profile
 */
class CollaborationReply extends Model
{
    use HasPublicUlid;

    protected $fillable = ['message'];

    protected function casts(): array
    {
        return ['adult_confirmed_at' => 'datetime', 'answered_at' => 'datetime'];
    }

    /** @return BelongsTo<CollaborationRequest, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(CollaborationRequest::class, 'collaboration_request_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasOne<IndividualProfile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(IndividualProfile::class, 'user_id', 'user_id');
    }

    /** @param Builder<$this> $query */
    public function scopeBetween(Builder $query, int $a, int $b): void
    {
        $query->where(fn (Builder $q) => $q->where('user_id', $a)->whereHas('post', fn (Builder $q) => $q->where('user_id', $b)))
            ->orWhere(fn (Builder $q) => $q->where('user_id', $b)->whereHas('post', fn (Builder $q) => $q->where('user_id', $a)));
    }
}
