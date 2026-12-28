<?php

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * A member's request to change their name. Names appear on certificates and
 * cards, so staff approve every change after sign-up.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $previous_name
 * @property string|null $previous_name_latin
 * @property string $given_name
 * @property string|null $family_name
 * @property string|null $name_latin
 * @property string $reason
 * @property string $status
 * @property int|null $decided_by
 * @property string|null $note
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property User $user
 */
class NameChange extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fullName(): string
    {
        return trim($this->given_name.' '.$this->family_name);
    }
}
