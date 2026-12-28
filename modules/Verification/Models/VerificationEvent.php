<?php

namespace Modules\Verification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Append-only claim timeline, including system events and evidence views.
 *
 * @property int $id
 * @property int $claim_id
 * @property string $event
 * @property int|null $actor_user_id
 * @property array<string, mixed>|null $meta
 * @property Carbon $created_at
 */
class VerificationEvent extends Model
{
    public const UPDATED_AT = null;

    /** Events the member may see on their own claim. */
    public const MEMBER_VISIBLE = ['submitted', 'more_info_requested', 'member_responded', 'approved', 'rejected', 'revoked', 'expired', 'withdrawn', 'work_email_sent', 'work_email_confirmed', 'confirmation_requested', 'organization_confirmed', 'organization_declined', 'disputed', 'evidence_purged', 'resubmitted', 'ended_by_edit', 'ended_by_email_change', 'restored'];

    protected $fillable = ['claim_id', 'event', 'actor_user_id', 'meta'];

    /** @return BelongsTo<VerificationClaim, $this> */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(VerificationClaim::class, 'claim_id');
    }

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }
}
