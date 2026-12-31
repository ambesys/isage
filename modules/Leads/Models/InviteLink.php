<?php

namespace Modules\Leads\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;

/**
 * A member's own link to invite colleagues with.
 *
 * @property int $id
 * @property int $user_id
 * @property string $code
 * @property Carbon|null $reminded_at
 * @property-read User|null $user
 */
class InviteLink extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'code'];

    protected function casts(): array
    {
        return ['reminded_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
