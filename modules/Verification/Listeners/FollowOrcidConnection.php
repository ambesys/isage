<?php

namespace Modules\Verification\Listeners;

use Modules\Profiles\Events\OrcidConnected;
use Modules\Profiles\Events\OrcidDisconnected;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Enums\RequestStatus;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;
use Modules\Verification\Services\ClaimEvents;

/** Signing in at ORCID approves the claim "this iD is mine" (level 1). It lasts as long as the connection. */
class FollowOrcidConnection
{
    public function connected(OrcidConnected $event): void
    {
        $link = $event->link;
        $request = VerificationRequest::query()->create([
            'requester_user_id' => $link->user_id, 'subject_type' => 'user', 'subject_id' => $link->user_id, 'kind' => ClaimType::OrcidControl->requestKind(),
            'status' => RequestStatus::Decided, 'submitted_at' => now(),
        ]);
        $claim = VerificationClaim::query()->create([
            'verification_request_id' => $request->id, 'claim_type' => ClaimType::OrcidControl, 'claimable_type' => $link->getMorphClass(), 'claimable_id' => $link->id,
            'claim_summary' => 'ORCID iD '.$link->value, 'status' => ClaimStatus::Pending, 'level' => ClaimType::OrcidControl->level(), 'method' => 'orcid',
        ]);
        $claim->forceFill(['status' => ClaimStatus::Approved, 'approved_at' => now(), 'decided_at' => now(), 'scope_note' => 'The member signed in at ORCID on '.now()->toFormattedDateString().'.'])->save();
        ClaimEvents::record($claim, 'approved', null, ['auto' => 'orcid']);
    }

    public function disconnected(OrcidDisconnected $event): void
    {
        $claims = VerificationClaim::query()->where('claimable_type', $event->link->getMorphClass())->where('claimable_id', $event->link->id)
            ->where('claim_type', ClaimType::OrcidControl)->where('status', ClaimStatus::Approved)->get();
        foreach ($claims as $claim) {
            $claim->forceFill(['status' => ClaimStatus::Withdrawn])->save();
            ClaimEvents::record($claim, 'withdrawn', $event->link->user_id);
        }
    }
}
