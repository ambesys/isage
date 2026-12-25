<?php

namespace Modules\Membership\Services;

use Modules\Identity\Models\User;
use Modules\Membership\Enums\HolderType;
use Modules\Membership\Models\MembershipType;
use Modules\Organizations\Models\Organization;

/**
 * D3: the category code comes from the member's primary role group, or from
 * organization_types.membership_code for organizations.
 */
class MembershipTypes
{
    public const INDIVIDUAL_FALLBACK = 'AP';

    public const ORGANIZATION_FALLBACK = 'OR';

    public function forUser(User $user): MembershipType
    {
        $group = $user->loadMissing('academicRoles')->primaryRole()?->role_group->value;

        return MembershipType::query()->where('holder_type', HolderType::Individual)->where('is_active', true)
            ->where('role_group', $group)->orderBy('sort_order')->first()
            ?? MembershipType::query()->where('code', self::INDIVIDUAL_FALLBACK)->firstOrFail();
    }

    public function forOrganization(Organization $organization): MembershipType
    {
        $code = $organization->loadMissing('type')->type->membership_code;

        return MembershipType::query()->where('holder_type', HolderType::Organization)->where('is_active', true)
            ->where('code', $code)->first()
            ?? MembershipType::query()->where('code', self::ORGANIZATION_FALLBACK)->firstOrFail();
    }
}
