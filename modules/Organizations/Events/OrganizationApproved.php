<?php

namespace Modules\Organizations\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Organizations\Models\Organization;

/** Consumed in Phase 2 by Membership (issue organization membership number). */
class OrganizationApproved
{
    use Dispatchable;

    public function __construct(public readonly Organization $organization) {}
}
