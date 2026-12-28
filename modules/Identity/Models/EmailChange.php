<?php

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * A member's change of the address they sign in with. Rows are deleted soon
 * after the link to the old address stops working (accounts:process-data-requests).
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $old_email
 * @property string $new_email
 * @property string $status
 * @property Carbon $expires_at
 * @property Carbon $undo_until
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $undone_at
 * @property Carbon $created_at
 * @property User $user
 */
class EmailChange extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id'];

    protected $hidden = ['old_email', 'new_email'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'undo_until' => 'datetime', 'confirmed_at' => 'datetime', 'undone_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param Builder<EmailChange> $query */
    public function scopeWaiting(Builder $query): void
    {
        $query->where('status', 'pending')->where('expires_at', '>', now());
    }

    public function isWaiting(): bool
    {
        return $this->status === 'pending' && $this->expires_at->isFuture();
    }

    /** Also after the member withdrew the change: whoever asked for it knew the password. */
    public function canBeUndone(): bool
    {
        return $this->undone_at === null && $this->undo_until->isFuture();
    }

    /** An address somebody just left. It stays theirs while they can still go back to it. */
    public static function reserves(string $email, ?int $exceptUserId = null): bool
    {
        return self::query()->where('old_email', mb_strtolower($email))->where('status', 'confirmed')->where('undo_until', '>', now())
            ->when($exceptUserId, fn ($q) => $q->where('user_id', '!=', $exceptUserId))->exists();
    }
}
