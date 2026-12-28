<?php

namespace Modules\Verification\Services;

use Modules\Identity\Models\User;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Publications\Models\PublicationClaim;
use Modules\Verification\Models\VerificationRequest;

/**
 * docs/NAVIGATION_AND_PERMISSIONS.md §5 hard rules: staff never decide a claim
 * they submitted, one about themselves, or one about an organization they represent.
 */
class ConflictOfInterest
{
    public function reason(User $reviewer, VerificationRequest $request): ?string
    {
        if ($request->requester_user_id === $reviewer->id || ($request->subject_type === 'user' && $request->subject_id === $reviewer->id)) {
            return 'You submitted this request, so you cannot review it.';
        }

        $organizationIds = [];
        if ($request->isOrganization()) {
            $organizationIds[] = $request->subject_id;
        }

        foreach ($request->claims as $claim) {
            if ($claim->claimable instanceof PublicationClaim && PublicationClaim::query()->where('publication_id', $claim->claimable->publication_id)->where('user_id', $reviewer->id)->exists()) {
                return 'You list this publication yourself, so you cannot review this request.';
            }
            if ($claim->organizationDecision()?->actor_user_id === $reviewer->id) {
                return 'You decided this request for the organization, so you cannot review it.';
            }
            if ($claim->claimable_type === (new OrganizationAffiliation)->getMorphClass()) {
                $organizationIds[] = OrganizationAffiliation::query()->whereKey($claim->claimable_id)->value('organization_id');
            }
        }

        if ($request->isOrganization() && OrganizationClaim::query()->where('claimant_user_id', $reviewer->id)->where('organization_id', $request->subject_id)->where('status', 'submitted')->exists()) {
            return 'You asked to manage this organization yourself, so you cannot review this request.';
        }

        $organizationIds = array_filter($organizationIds);
        if ($organizationIds !== [] && OrganizationMember::query()->where('user_id', $reviewer->id)->whereIn('organization_id', $organizationIds)->exists()) {
            return 'You represent the organization in this request, so you cannot review it.';
        }

        return null;
    }

    /** Permission rule: organization staff decide organization requests only. */
    public static function canDecide(User $reviewer, VerificationRequest $request): bool
    {
        return $reviewer->can('verification.decide') && ($request->isOrganization() || $reviewer->can('verification.decide_individual'));
    }

    public static function canViewEvidence(User $reviewer, VerificationRequest $request): bool
    {
        return $reviewer->can('verification.view_evidence') && ($request->isOrganization() || $reviewer->can('verification.decide_individual'));
    }
}
