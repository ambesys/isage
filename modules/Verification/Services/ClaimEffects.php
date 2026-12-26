<?php

namespace Modules\Verification\Services;

use Illuminate\Support\Facades\Schema;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\ProfileLink;
use Modules\Publications\Actions\Authorship;
use Modules\Publications\Models\PublicationClaim;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Models\VerificationClaim;

/**
 * Keeps the denormalised `verification_status` on profile items (used by
 * directory filters later) in step with approved claims. Badges themselves
 * are always computed from claims.
 */
class ClaimEffects
{
    public function __construct(private readonly Authorship $authorship) {}

    public function approved(VerificationClaim $claim): void
    {
        if ($claim->claimable instanceof PublicationClaim) {
            $this->authorship->confirm($claim->claimable);
        }
        $this->setItemStatus($claim, 'verified');
    }

    public function withdrawn(VerificationClaim $claim): void
    {
        // Another approved claim may still cover the same item.
        $stillVerified = VerificationClaim::query()
            ->where('claimable_type', $claim->claimable_type)->where('claimable_id', $claim->claimable_id)
            ->whereKeyNot($claim->id)->where('status', 'approved')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();

        if (! $stillVerified) {
            $this->setItemStatus($claim, 'self_declared');
            if ($claim->claimable instanceof ProfileLink) {
                $claim->claimable->unprove();
            }
            if ($claim->claimable instanceof PublicationClaim) {
                $this->authorship->withdraw($claim->claimable, hide: $claim->status === ClaimStatus::Revoked);
            }
        }

        if (in_array($claim->claim_type, [ClaimType::OrgExistence, ClaimType::OrgRepresentativeAuthority], true)) {
            Organization::query()->whereKey($claim->claimable_id)->update(['verification_status' => 'revoked']);
        }
    }

    private function setItemStatus(VerificationClaim $claim, string $status): void
    {
        $item = $claim->claimable;
        if ($item && ! $item instanceof Organization && Schema::hasColumn($item->getTable(), 'verification_status')) {
            $item->forceFill(['verification_status' => $status])->saveQuietly();
        }
    }
}
