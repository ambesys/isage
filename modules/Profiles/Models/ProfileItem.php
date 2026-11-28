<?php

namespace Modules\Profiles\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Identity\Models\User;
use Modules\Organizations\Models\Organization;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * Base class for repeatable profile entries (experience, qualifications, …).
 * Every item is owned by exactly one user; ownership is enforced by ProfileItemPolicy.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 */
abstract class ProfileItem extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid', 'user_id', 'verification_status'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }
}
