<?php

namespace Modules\Membership\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Append-only.
 *
 * @property int $id
 * @property string|null $from_status
 * @property string $to_status
 * @property string $reason_code
 * @property string|null $reason_text
 * @property int|null $actor_user_id
 * @property Carbon $created_at
 */
class MembershipStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'membership_status_history';

    protected $fillable = ['membership_id', 'from_status', 'to_status', 'reason_code', 'reason_text', 'actor_user_id'];

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }
}
