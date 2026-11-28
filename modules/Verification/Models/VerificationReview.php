<?php

namespace Modules\Verification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $reviewer_user_id
 * @property string $decision
 * @property string|null $reason_code
 * @property string|null $public_reason
 * @property string|null $internal_note
 * @property Carbon $created_at
 */
class VerificationReview extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['claim_id', 'reviewer_user_id', 'decision', 'reason_code', 'public_reason', 'internal_note'];

    protected function casts(): array
    {
        return ['internal_note' => 'encrypted'];
    }
}
