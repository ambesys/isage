<?php

namespace Modules\Verification\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Services\Workspace;
use Modules\Verification\Actions\RepresentativeConfirmation;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationEvent;

/**
 * /app/org/{organization}/affiliations: owners and admins confirm members'
 * affiliations. They see the member's name and what the member listed — no evidence.
 */
class OrganizationAffiliationsController
{
    public function index(Request $request, Organization $organization, RepresentativeConfirmation $confirmation, Workspace $workspace): Response
    {
        abort_unless($organization->roleOf($request->user())?->atLeast(OrgRole::Admin), 404);

        return Inertia::render('App/Org/Affiliations', [
            'workspace' => $workspace->frame($organization, $request->user()),
            'my_name' => $request->user()->name,
            'shown_as' => $confirmation->lastShownAs($request->user()),
            'pending' => $confirmation->pending($organization)->map(fn (VerificationClaim $c) => [
                'ulid' => $c->ulid,
                'member' => $c->request->requester->name,
                'summary' => $c->claim_summary,
                'requested_at' => $c->created_at->toFormattedDateString(),
                'is_self' => $c->request->requester_user_id === $request->user()->id,
            ]),
            'decided' => $confirmation->decided($organization)->map(fn (VerificationEvent $e) => [
                'id' => $e->id,
                'member' => $e->claim->request->requester->name,
                'summary' => $e->claim->claim_summary,
                'decision' => $e->event === 'organization_confirmed' ? 'Confirmed' : 'Declined',
                'at' => $e->created_at->toFormattedDateString(),
                // Other representatives are not named: they may have chosen to show only their role.
                'by_me' => $e->actor_user_id === $request->user()->id,
                'now' => $this->outcome($e),
            ]),
        ]);
    }

    public function confirm(Request $request, Organization $organization, VerificationClaim $claim, RepresentativeConfirmation $confirmation): RedirectResponse
    {
        $confirmation->confirm($organization, $request->user(), $claim, $this->shownAs($request));

        return back()->with('success', 'Affiliation confirmed. The member has been notified.');
    }

    public function decline(Request $request, Organization $organization, VerificationClaim $claim, RepresentativeConfirmation $confirmation): RedirectResponse
    {
        $confirmation->decline($organization, $request->user(), $claim, $this->shownAs($request));

        return back()->with('success', 'Declined. The member has been told and can dispute it.');
    }

    private function outcome(VerificationEvent $event): ?string
    {
        $claim = $event->claim;
        $confirmed = $event->event === 'organization_confirmed';

        return match ($claim->status) {
            ClaimStatus::Approved => $confirmed ? 'Valid until '.$claim->expires_at?->toFormattedDateString() : 'Confirmed later by our staff',
            ClaimStatus::Pending, ClaimStatus::MoreInfo => $confirmed ? null : 'The member can dispute it',
            ClaimStatus::Rejected => 'Closed, not confirmed',
            default => $claim->status->label(),
        };
    }

    /** Without a choice, the name is not shown. */
    private function shownAs(Request $request): string
    {
        return $request->validate(['shown_as' => ['nullable', Rule::in(['name', 'role'])]])['shown_as'] ?? 'role';
    }
}
