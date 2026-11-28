<?php

namespace Modules\Organizations\Policies;

use Modules\Identity\Models\User;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;

class OrganizationPolicy
{
    public function view(?User $user, Organization $organization): bool
    {
        return $organization->isPublic()
            || $organization->roleOf($user) !== null
            || ($user?->can('organizations.manage') ?? false);
    }

    /** Org workspace: any representative may open it (viewers read-only). */
    public function workspace(User $user, Organization $organization): bool
    {
        return $organization->roleOf($user) !== null;
    }

    public function update(User $user, Organization $organization): bool
    {
        return $user->isActive()
            && $organization->isPublic()
            && ($organization->roleOf($user)?->atLeast(OrgRole::Editor) ?? false);
    }

    public function manageRepresentatives(User $user, Organization $organization): bool
    {
        return $user->isActive()
            && $organization->isPublic()
            && ($organization->roleOf($user)?->atLeast(OrgRole::Admin) ?? false);
    }
}
