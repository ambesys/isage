<?php

namespace Modules\Verification\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Verification\Actions\RepresentativeConfirmation;
use Modules\Verification\Models\VerificationClaim;

/**
 * /app/org/{organization}/affiliations: owners and admins confirm members'
 * affiliations. They see the member's name and what the member listed — no evidence.
 */
class OrganizationAffiliationsController
{
    public function index(Request $request, Organization $organization, RepresentativeConfirmation $confirmation): Response
    {
        abort_unless($organization->roleOf($request->user())?->atLeast(OrgRole::Admin), 404);

        return Inertia::render('App/Org/Affiliations', [
            'organization' => ['ulid' => $organization->ulid, 'name' => $organization->official_name],
            'my_name' => $request->user()->name,
            'shown_as' => $confirmation->lastShownAs($request->user()),
            'pending' => $confirmation->pending($organization)->map(fn (VerificationClaim $c) => [
                'ulid' => $c->ulid,
                'member' => $c->request->requester->name,
                'summary' => $c->claim_summary,
                'requested_at' => $c->created_at->toFormattedDateString(),
                'is_self' => $c->request->requester_user_id === $request->user()->id,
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

    /** Without a choice, the name is not shown. */
    private function shownAs(Request $request): string
    {
        return $request->validate(['shown_as' => ['nullable', Rule::in(['name', 'role'])]])['shown_as'] ?? 'role';
    }
}
