<?php

namespace Modules\Membership\Services;

use Modules\Identity\Models\User;
use Modules\Membership\Models\Membership;
use Modules\Organizations\Contracts\WorkspacePart;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;

/** ID and certificate of the organization, on the tabs Overview and Settings. */
class OrganizationMembershipPart implements WorkspacePart
{
    public function __construct(private readonly MembershipPresenter $presenter) {}

    public function key(): string
    {
        return 'membership';
    }

    public function tab(Organization $organization, User $user): ?array
    {
        return null;
    }

    public function data(Organization $organization, User $user): ?array
    {
        return [
            'membership' => $this->presenter->present(Membership::query()->where('organization_id', $organization->id)->first()),
            'manage' => $user->isActive() && ($organization->roleOf($user)?->atLeast(OrgRole::Admin) ?? false),
            'share_url' => session('share_url'),
        ];
    }
}
