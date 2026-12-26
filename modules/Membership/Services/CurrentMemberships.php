<?php

namespace Modules\Membership\Services;

use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\Membership;
use Modules\Shared\Contracts\ActiveMemberships;

class CurrentMemberships implements ActiveMemberships
{
    public function has(int $userId): bool
    {
        return Membership::query()->where('user_id', $userId)->where('status', MembershipStatus::Active)->exists();
    }
}
