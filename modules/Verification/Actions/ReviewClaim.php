<?php

namespace Modules\Verification\Actions;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Organizations\Actions\ReviewOrganizationClaim;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Models\OrganizationDomain;
use Modules\Platform\Services\Audit;
use Modules\Shared\Contracts\CheckedTitles;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Enums\RequestStatus;
use Modules\Verification\Models\EmailCode;
use Modules\Verification\Models\ReasonCode;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;
use Modules\Verification\Services\ClaimEffects;
use Modules\Verification\Services\ClaimEvents;
use Modules\Verification\Services\ConflictOfInterest;
use Modules\Verification\Services\VerificationNotifier;

/**
 * Staff decisions (docs/MEMBERSHIP_AND_VERIFICATION_WORKFLOWS.md §5.4).
 * Decisions apply to every open claim in the request; revocation is per claim.
 * Member-visible reasons and internal notes are stored separately.
 */
class ReviewClaim
{
    public function __construct(
        private readonly ConflictOfInterest $coi,
        private readonly ClaimEffects $effects,
        private readonly VerificationNotifier $notifier,
        private readonly ReviewOrganizationClaim $organizationReview,
        private readonly Audit $audit,
        private readonly CheckedTitles $titles,
    ) {}

    public function assign(VerificationRequest $request, User $reviewer, ?User $assignee): void
    {
        $this->guardOpen($request);
        if ($assignee && ($reason = $this->coi->reason($assignee, $request))) {
            throw ValidationException::withMessages(['assignee' => $reason]);
        }

        $request->forceFill([
            'assigned_reviewer_id' => $assignee?->id,
            'status' => $request->status === RequestStatus::Submitted && $assignee ? RequestStatus::UnderReview : $request->status,
        ])->save();

        foreach ($request->claims as $claim) {
            ClaimEvents::record($claim, $assignee ? 'assigned' : 'unassigned', $reviewer->id, ['assignee' => $assignee?->id]);
        }
    }

    public function escalate(VerificationRequest $request, User $reviewer, string $note): void
    {
        $this->guard($request, $reviewer);
        $request->forceFill(['assigned_reviewer_id' => null])->save();
        foreach ($request->claims as $claim) {
            ClaimEvents::record($claim, 'escalated', $reviewer->id, ['note' => $note]);
        }
    }

    public function approve(VerificationRequest $request, User $reviewer, string $scopeNote, ?CarbonInterface $expiresAt = null, ?string $internalNote = null): void
    {
        $this->guard($request, $reviewer);
        $member = $request->isOrganization() ? null : $request->subject_id;
        $before = $member ? $this->titles->for($member) : null;

        DB::transaction(function () use ($request, $reviewer, $scopeNote, $expiresAt, $internalNote) {
            foreach ($this->openClaims($request) as $claim) {
                $claim->forceFill([
                    'status' => ClaimStatus::Approved, 'scope_note' => $scopeNote, 'approved_at' => now(), 'decided_at' => now(),
                    'expires_at' => $expiresAt, 'review_due_at' => $expiresAt,
                ])->save();
                $claim->reviews()->create(['reviewer_user_id' => $reviewer->id, 'decision' => 'approve', 'public_reason' => $scopeNote, 'internal_note' => $internalNote]);
                ClaimEvents::record($claim, 'approved', $reviewer->id);
                $this->effects->approved($claim);
            }

            $this->decide($request);

            if ($request->isOrganization()) {
                $this->approveOrganization($request, $reviewer, $scopeNote);
            }

            $this->audit->record('verification.approved', $request, ['expires_at' => $expiresAt?->toDateString()], $reviewer->id, 'admin');
        });

        $title = $member ? $this->titles->for($member) : null;
        $this->notifier->toRequester($request, 'Verification approved', array_filter([
            'Your request has been approved: '.$request->claims()->value('claim_summary').'.',
            'What was confirmed: '.$scopeNote,
            $title !== null && $title !== $before ? "Your certificate and member card can now show your title, {$title}. Under Membership you choose whether they do." : null,
        ]));
        $this->tellOrganization($request, 'confirmed the affiliation, after checking what the member sent');
    }

    public function reject(VerificationRequest $request, User $reviewer, string $reasonCode, ?string $publicReason, ?string $internalNote = null): void
    {
        $this->guard($request, $reviewer);
        $message = $this->memberMessage($reasonCode, 'reject', $publicReason);

        DB::transaction(function () use ($request, $reviewer, $reasonCode, $message, $internalNote) {
            foreach ($this->openClaims($request) as $claim) {
                $claim->forceFill(['status' => ClaimStatus::Rejected, 'decided_at' => now()])->save();
                $claim->reviews()->create(['reviewer_user_id' => $reviewer->id, 'decision' => 'reject', 'reason_code' => $reasonCode, 'public_reason' => $message, 'internal_note' => $internalNote]);
                ClaimEvents::record($claim, 'rejected', $reviewer->id, ['reason_code' => $reasonCode]);
            }

            $this->decide($request);

            if ($request->isOrganization() && ($orgClaim = $this->organizationClaim($request))) {
                $this->organizationReview->reject($orgClaim, $reviewer, $message);
            }

            $this->audit->record('verification.rejected', $request, ['reason_code' => $reasonCode], $reviewer->id, 'admin');
        });

        $this->notifier->toRequester($request, 'Verification not approved', [
            'We could not approve your request: '.$request->claims()->value('claim_summary').'.',
            'Reason: '.$message,
            'You can submit a new request with different evidence.',
        ]);
        $this->tellOrganization($request, 'did not confirm the affiliation either');
    }

    public function requestInfo(VerificationRequest $request, User $reviewer, ?string $reasonCode, string $message, ?string $internalNote = null): void
    {
        $this->guard($request, $reviewer);
        $text = $reasonCode ? $this->memberMessage($reasonCode, 'request_info', $message) : $message;

        DB::transaction(function () use ($request, $reviewer, $reasonCode, $text, $internalNote) {
            foreach ($this->openClaims($request) as $claim) {
                $claim->forceFill(['status' => ClaimStatus::MoreInfo])->save();
                $claim->reviews()->create(['reviewer_user_id' => $reviewer->id, 'decision' => 'request_info', 'reason_code' => $reasonCode, 'public_reason' => $text, 'internal_note' => $internalNote]);
                ClaimEvents::record($claim, 'more_info_requested', $reviewer->id);
            }

            $request->forceFill(['status' => RequestStatus::MoreInfoRequested, 'more_info_requested_at' => now()])->save();
            $this->audit->record('verification.info_requested', $request, ['reason_code' => $reasonCode], $reviewer->id, 'admin');
        });

        $this->notifier->toRequester($request, 'More information needed for your verification request', [
            $text,
            'Please respond within '.settings('verification.more_info_timeout_days').' days, otherwise the request is withdrawn automatically.',
        ]);
    }

    public function revoke(VerificationClaim $claim, User $reviewer, string $reasonCode, ?string $publicReason, ?string $internalNote = null): void
    {
        if ($claim->status !== ClaimStatus::Approved) {
            throw ValidationException::withMessages(['claim' => 'Only approved claims can be revoked.']);
        }
        if ($reason = $this->coi->reason($reviewer, $claim->request)) {
            throw ValidationException::withMessages(['claim' => $reason]);
        }

        $message = $this->memberMessage($reasonCode, 'revoke', $publicReason);

        DB::transaction(function () use ($claim, $reviewer, $reasonCode, $message, $internalNote) {
            $claim->forceFill(['status' => ClaimStatus::Revoked, 'revoked_at' => now()])->save();
            $claim->reviews()->create(['reviewer_user_id' => $reviewer->id, 'decision' => 'revoke', 'reason_code' => $reasonCode, 'public_reason' => $message, 'internal_note' => $internalNote]);
            ClaimEvents::record($claim, 'revoked', $reviewer->id, ['reason_code' => $reasonCode]);
            $this->effects->withdrawn($claim);
            $this->audit->record('verification.revoked', $claim, ['reason_code' => $reasonCode], $reviewer->id, 'admin');
        });

        $this->notifier->toRequester($claim->request, 'Verification revoked', [
            'The verification of "'.$claim->claim_summary.'" has been revoked and its badge removed.',
            'Reason: '.$message,
        ]);
    }

    /** After a dispute, the organization hears the result but never what the member sent. */
    private function tellOrganization(VerificationRequest $request, string $result): void
    {
        foreach ($request->claims()->with('events')->get()->filter(fn (VerificationClaim $c) => $c->isDisputed()) as $claim) {
            $this->notifier->toRepresentatives($claim, 'Dispute decided', [
                $request->requester->name.', '.$claim->claim_summary.': our staff '.$result.'.',
            ]);
        }
    }

    private function guard(VerificationRequest $request, User $reviewer): void
    {
        $this->guardOpen($request);
        if ($reason = $this->coi->reason($reviewer, $request)) {
            throw ValidationException::withMessages(['request' => $reason]);
        }
    }

    private function guardOpen(VerificationRequest $request): void
    {
        if (! $request->status->isOpen()) {
            throw ValidationException::withMessages(['request' => 'This request has already been decided or withdrawn.']);
        }
    }

    /** @return Collection<int, VerificationClaim> */
    private function openClaims(VerificationRequest $request): Collection
    {
        return $request->claims()->get()->filter(fn (VerificationClaim $c) => $c->status->isOpen())->values();
    }

    private function decide(VerificationRequest $request): void
    {
        $request->forceFill(['status' => RequestStatus::Decided])->save();

        $purgeAfter = now()->addDays((int) settings('verification.evidence_retention_days'))->toDateString();
        foreach ($request->claims as $claim) {
            $claim->evidence()->whereNull('purged_at')->whereNotNull('file_path')->update(['purge_after' => $purgeAfter]);
        }
    }

    private function memberMessage(string $code, string $appliesTo, ?string $custom): string
    {
        $reason = ReasonCode::query()->where('code', $code)->where('applies_to', $appliesTo)->where('is_active', true)->first();
        if (! $reason) {
            throw ValidationException::withMessages(['reason_code' => 'Choose a valid reason.']);
        }

        return trim((string) $custom) !== '' ? trim((string) $custom) : (string) ($reason->member_message ?? $reason->label);
    }

    private function organizationClaim(VerificationRequest $request): ?OrganizationClaim
    {
        return OrganizationClaim::query()->where('verification_request_id', $request->id)->where('status', 'submitted')->first();
    }

    private function approveOrganization(VerificationRequest $request, User $reviewer, string $scopeNote): void
    {
        $organization = Organization::query()->findOrFail($request->subject_id);

        if ($orgClaim = $this->organizationClaim($request)) {
            $this->organizationReview->approve($orgClaim, $reviewer, $scopeNote); // publishes, sets owner, fires OrganizationApproved
        }

        $organization->forceFill(['verification_status' => 'verified', 'verified_at' => now()])->save();

        // Domains: confirmed by a work-email code, otherwise checked by staff against the website.
        $confirmedDomains = EmailCode::query()->whereIn('claim_id', $request->claims->pluck('id'))->whereNotNull('confirmed_at')->pluck('domain')->all();
        foreach (OrganizationDomain::query()->where('organization_id', $organization->id)->whereNull('verified_at')->get() as $domain) {
            $domain->forceFill(['verified_at' => now(), 'verification_method' => in_array($domain->domain, $confirmedDomains, true) ? 'email' : 'admin'])->save();
        }
    }
}
