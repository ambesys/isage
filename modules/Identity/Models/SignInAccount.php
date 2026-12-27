<?php

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An account at another company that a member can sign in with.
 *
 * @property int $id
 * @property int $user_id
 * @property string $provider
 * @property string $subject
 * @property Carbon $created_at
 * @property-read User|null $user
 */
class SignInAccount extends Model
{
    protected $fillable = ['user_id', 'provider', 'subject'];

    protected $hidden = ['subject'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
