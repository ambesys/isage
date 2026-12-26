<?php

namespace Modules\Organizations\Contracts;

use Modules\Identity\Models\User;
use Modules\Organizations\Models\Organization;

/** A few of the people of an organization, for its page. The Search module knows them. */
interface OrganizationPeople
{
    /** @return array{total: int, people: array<int, array{name: string, url: string, position: string|null, confirmed: string|null}>, url: string}|null */
    public function preview(Organization $organization, ?User $viewer): ?array;
}
