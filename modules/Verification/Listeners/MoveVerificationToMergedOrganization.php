<?php

namespace Modules\Verification\Listeners;

use Modules\Organizations\Events\OrganizationsMerged;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;

class MoveVerificationToMergedOrganization
{
    public function handle(OrganizationsMerged $event): void
    {
        $event->moved['verification_requests'] = VerificationRequest::query()
            ->where('subject_type', 'organization')->where('subject_id', $event->duplicate->id)
            ->update(['subject_id' => $event->kept->id]);

        VerificationClaim::query()
            ->where('claimable_type', $event->duplicate->getMorphClass())->where('claimable_id', $event->duplicate->id)
            ->update(['claimable_id' => $event->kept->id]);
    }
}
