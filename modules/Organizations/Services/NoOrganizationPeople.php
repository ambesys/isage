<?php

namespace Modules\Organizations\Services;

use Modules\Identity\Models\User;
use Modules\Organizations\Contracts\OrganizationPeople;
use Modules\Organizations\Models\Organization;

class NoOrganizationPeople implements OrganizationPeople
{
    public function preview(Organization $organization, ?User $viewer): ?array
    {
        return null;
    }
}
