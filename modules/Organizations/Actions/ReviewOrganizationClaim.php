<?php

namespace Modules\Organizations\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Organizations\Enums\OrganizationStatus;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Events\OrganizationApproved;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Models\OrganizationDomain;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Platform\Services\Audit;

/**
 * Staff decision on an organization claim. Phase 1: approve/reject with a
 * recorded reason. Phase 2 adds evidence-based verification on top.
 */
class ReviewOrganizationClaim
{
    public function __construct(private readonly Audit $audit) {}

    public function approve(OrganizationClaim $claim, User $reviewer, ?string $note = null): void
    {
        $this->guard($claim, $reviewer);

        DB::transaction(function () use ($claim, $reviewer, $note) {
            $organization = $claim->organization;
            if ($claim->kind === 'existing') {
                $this->guardExisting($organization);
            }

            $claim->update([
                'status' => 'approved',
                'decision_reason' => $note,
                'decided_by' => $reviewer->id,
                'decided_at' => now(),
            ]);

            $organization->update(['status' => OrganizationStatus::Active]);

            OrganizationMember::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'user_id' => $claim->claimant_user_id],
                ['role' => OrgRole::Owner->value, 'granted_via' => 'claim', 'granted_by' => $reviewer->id],
            );

            if ($organization->website_url && ($host = parse_url($organization->website_url, PHP_URL_HOST))) {
                OrganizationDomain::query()->firstOrCreate(
                    ['domain' => preg_replace('/^www\./', '', strtolower($host))],
                    ['organization_id' => $organization->id, 'is_primary' => true], // unverified until Phase 2 domain check
                );
            }

            $this->audit->record('organization.claim_approved', $organization, ['claim' => $claim->ulid, 'owner_user_id' => $claim->claimant_user_id], $reviewer->id, 'admin');
        });

        OrganizationApproved::dispatch($claim->organization);
    }

    public function reject(OrganizationClaim $claim, User $reviewer, string $reason): void
    {
        $this->guard($claim, $reviewer);

        DB::transaction(function () use ($claim, $reviewer, $reason) {
            $claim->update([
                'status' => 'rejected',
                'decision_reason' => $reason,
                'decided_by' => $reviewer->id,
                'decided_at' => now(),
            ]);

            if ($claim->kind === 'new') {
                $claim->organization->update(['status' => OrganizationStatus::Rejected]);
            }

            $this->audit->record('organization.claim_rejected', $claim->organization, ['claim' => $claim->ulid, 'reason' => $reason], $reviewer->id, 'admin');
        });
    }

    /** Two people can ask for one page. After the first approval, the owner invites the others. */
    private function guardExisting(Organization $organization): void
    {
        $locked = Organization::query()->whereKey($organization->id)->lockForUpdate()->first();
        if ($locked === null || ! $locked->isPublic()) {
            throw ValidationException::withMessages(['request' => 'This page is not public, so it cannot be given to anyone.']);
        }
        if ($locked->hasOwner()) {
            throw ValidationException::withMessages(['request' => 'This page already has an owner. Decline this request and suggest asking the owner for an invitation.']);
        }
    }

    private function guard(OrganizationClaim $claim, User $reviewer): void
    {
        if ($claim->status !== 'submitted') {
            throw ValidationException::withMessages(['claim' => 'This claim has already been decided.']);
        }

        // Conflict of interest: staff never decide their own claims.
        if ($claim->claimant_user_id === $reviewer->id) {
            throw ValidationException::withMessages(['claim' => 'You cannot review your own claim.']);
        }
    }
}
