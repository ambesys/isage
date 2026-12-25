<?php

namespace Modules\Organizations\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Organizations\Models\Organization;

/** Consumed by Membership: the category follows the organization type (D3). */
class OrganizationTypeChanged
{
    use Dispatchable;

    public function __construct(public readonly Organization $organization) {}
}
