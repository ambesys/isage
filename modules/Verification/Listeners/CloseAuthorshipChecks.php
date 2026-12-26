<?php

namespace Modules\Verification\Listeners;

use Modules\Publications\Models\PublicationClaim;
use Modules\Verification\Actions\MemberClaimActions;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Services\ClaimEvents;
use Modules\Verification\Services\EvidenceStore;

/** The member removed the publication or changed what they typed, so the check no longer fits. */
class CloseAuthorshipChecks
{
    public function __construct(private readonly EvidenceStore $store) {}

    public function handle(PublicationClaim $publication): void
    {
        $claims = VerificationClaim::query()->with('request')->where('claimable_type', $publication->getMorphClass())->where('claimable_id', $publication->id)->get();
        foreach ($claims as $claim) {
            if ($claim->status->isOpen()) {
                MemberClaimActions::close($claim->request, 'withdrawn', $publication->user_id, false, $this->store);
            } elseif ($claim->status === ClaimStatus::Approved) {
                $claim->forceFill(['status' => ClaimStatus::Withdrawn])->save();
                ClaimEvents::record($claim, 'withdrawn', $publication->user_id);
            }
        }
    }
}
