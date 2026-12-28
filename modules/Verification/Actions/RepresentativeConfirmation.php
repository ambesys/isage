<?php

namespace Modules\Verification\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Platform\Services\Audit;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Enums\RequestStatus;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationEvent;
use Modules\Verification\Models\VerificationRequest;
use Modules\Verification\Services\ClaimEffects;
use Modules\Verification\Services\ClaimEvents;
use Modules\Verification\Services\ClaimTargets;
use Modules\Verification\Services\VerificationNotifier;

/**
 * Auto path: an owner/admin of the linked organization confirms a member's
 * affiliation. Representatives see only what the member listed, never evidence.
 * A decline leaves the claim open, so that the member can dispute it with staff.
 * Representatives are told that the member sees who decided, and choose
 * whether that is their name or only their role.
 */
class RepresentativeConfirmation
{
    public function __construct(
        private readonly ClaimTargets $targets,
        private readonly ClaimEffects $effects,
        private readonly VerificationNotifier $notifier,
        private readonly Audit $audit,
    ) {}

    public function request(User $user, string $affiliationUlid): VerificationClaim
    {
        /** @var OrganizationAffiliation $affiliation */
        $affiliation = $this->targets->resolve(ClaimType::Affiliation, $affiliationUlid, $user);
        $organization = Organization::query()->find($affiliation->getAttribute('organization_id'));

        $hasReps = $organization?->representatives()->whereIn('role', [OrgRole::Owner->value, OrgRole::Admin->value])->where('user_id', '!=', $user->id)->exists();
        if (! $organization || ! $organization->isPublic() || ! $hasReps) {
            throw ValidationException::withMessages(['target' => 'This organization has no representatives who can confirm affiliations yet. Upload documents for staff review instead.']);
        }

        SubmitClaim::assertNoOpenOrApprovedClaim($affiliation->getMorphClass(), $affiliation->getKey(), ClaimType::Affiliation);

        $claim = DB::transaction(function () use ($user, $affiliation) {
            $this->targets->lock($affiliation);
            $request = VerificationRequest::query()->create([
                'requester_user_id' => $user->id, 'subject_type' => 'user', 'subject_id' => $user->id, 'kind' => 'affiliation',
                'status' => RequestStatus::Submitted, 'submitted_at' => now(),
            ]);

            $claim = VerificationClaim::query()->create([
                'verification_request_id' => $request->id, 'claim_type' => ClaimType::Affiliation,
                'claimable_type' => $affiliation->getMorphClass(), 'claimable_id' => $affiliation->getKey(),
                'claim_summary' => $this->targets->summary(ClaimType::Affiliation, $affiliation),
                'status' => ClaimStatus::Pending, 'level' => ClaimType::Affiliation->level(), 'method' => 'rep_confirmation',
            ]);
            ClaimEvents::record($claim, 'confirmation_requested', $user->id);

            return $claim;
        });

        $this->notifier->confirmationRequested($organization, $claim, $user->name);

        return $claim;
    }

    /** @return Collection<int, VerificationClaim> */
    public function pending(Organization $organization): Collection
    {
        $affiliationIds = OrganizationAffiliation::query()->where('organization_id', $organization->id)->pluck('id');

        return VerificationClaim::query()->with('request.requester')
            ->where('claimable_type', (new OrganizationAffiliation)->getMorphClass())->whereIn('claimable_id', $affiliationIds)
            ->where('method', 'rep_confirmation')->where('status', ClaimStatus::Pending)->oldest('id')->get();
    }

    /** @return Collection<int, VerificationEvent> the latest decisions of this organization, newest first */
    public function decided(Organization $organization): Collection
    {
        $affiliationIds = OrganizationAffiliation::query()->where('organization_id', $organization->id)->pluck('id');

        return VerificationEvent::query()->with('claim.request.requester')->whereIn('event', ['organization_confirmed', 'organization_declined'])
            ->whereHas('claim', fn ($q) => $q->where('claimable_type', (new OrganizationAffiliation)->getMorphClass())->whereIn('claimable_id', $affiliationIds))
            ->latest('id')->limit(50)->get();
    }

    /** How this representative was shown last time; the first time, by name. */
    public function lastShownAs(User $rep): string
    {
        return VerificationEvent::query()->where('actor_user_id', $rep->id)->whereIn('event', ['organization_confirmed', 'organization_declined'])
            ->latest('id')->first()->meta['shown_as'] ?? 'name';
    }

    /** @param 'name'|'role' $shownAs what the member sees; staff always see the name */
    public function confirm(Organization $organization, User $rep, VerificationClaim $claim, string $shownAs = 'role'): void
    {
        $this->guard($organization, $rep, $claim);

        DB::transaction(function () use ($organization, $rep, $claim, $shownAs) {
            $claim->forceFill([
                'status' => ClaimStatus::Approved, 'approved_at' => now(), 'decided_at' => now(),
                'expires_at' => now()->addMonths(12),
                'scope_note' => 'Confirmed by a representative of '.$organization->official_name.' on '.now()->toFormattedDateString().'.',
            ])->save();
            $claim->evidence()->create(['evidence_type' => 'rep_confirmation', 'note' => 'Confirmed by an organization representative.', 'uploaded_by' => $rep->id]);
            ClaimEvents::record($claim, 'organization_confirmed', $rep->id, ['shown_as' => $shownAs]);
            ClaimEvents::record($claim, 'approved', $rep->id, ['auto' => 'rep_confirmation']);
            $claim->request->forceFill(['status' => RequestStatus::Decided])->save();
            $this->effects->approved($claim);
            $this->audit->record('verification.auto_approved', $claim, ['method' => 'rep_confirmation', 'organization_id' => $organization->id, 'shown_as' => $shownAs], $rep->id);
        });

        $this->notifier->toRequester($claim->request, 'Affiliation confirmed', [$organization->official_name.' confirmed your affiliation: '.$claim->claim_summary.'.']);
    }

    /** @param 'name'|'role' $shownAs what the member sees; staff always see the name */
    public function decline(Organization $organization, User $rep, VerificationClaim $claim, string $shownAs = 'role'): void
    {
        $this->guard($organization, $rep, $claim);

        DB::transaction(function () use ($organization, $rep, $claim, $shownAs) {
            $claim->forceFill(['status' => ClaimStatus::MoreInfo, 'method' => 'staff_review'])->save();
            ClaimEvents::record($claim, 'organization_declined', $rep->id, ['shown_as' => $shownAs]);
            $claim->request->forceFill(['status' => RequestStatus::MoreInfoRequested, 'more_info_requested_at' => now()])->save();
            $this->audit->record('verification.representative_declined', $claim, ['organization_id' => $organization->id, 'shown_as' => $shownAs], $rep->id);
        });

        $this->notifier->toRequester($claim->request, 'Your organization did not confirm the affiliation', [
            'The organization did not confirm "'.$claim->claim_summary.'".',
            'If this is wrong, you can dispute it: say why, or upload a document such as an appointment letter. Our staff then decide.',
            'Without an answer, the request closes after '.settings('verification.more_info_timeout_days').' days.',
        ]);
    }

    private function guard(Organization $organization, User $rep, VerificationClaim $claim): void
    {
        $role = $organization->roleOf($rep);
        $belongs = $this->pending($organization)->contains('id', $claim->id);

        abort_unless($role !== null && $role->atLeast(OrgRole::Admin) && $belongs, 404);

        if ($claim->request->requester_user_id === $rep->id) {
            throw ValidationException::withMessages(['claim' => 'You cannot confirm your own affiliation.']);
        }
    }
}
