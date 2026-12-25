<?php

namespace Modules\Organizations\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Organizations\Models\OrganizationClaim;

/** Consumed by Verification, which opens an evidence-based verification request. */
class OrganizationClaimSubmitted
{
    use Dispatchable;

    public function __construct(public readonly OrganizationClaim $claim) {}
}
