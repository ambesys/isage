<?php

namespace Modules\Membership\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;

/**
 * A member who supports the network, or reported a payment for it.
 *
 * @property int $id
 * @property int $user_id
 * @property string $code
 * @property Carbon|null $first_checked_at
 * @property User $user
 */
class Supporter extends Model
{
    protected $fillable = ['user_id', 'code'];

    protected function casts(): array
    {
        return ['first_checked_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<SupporterPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SupporterPayment::class);
    }

    public function displayCode(): string
    {
        return implode('-', str_split($this->code, 4));
    }
}
