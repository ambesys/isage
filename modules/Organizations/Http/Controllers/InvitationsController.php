<?php

namespace Modules\Organizations\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Organizations\Actions\ManageRepresentatives;
use Modules\Organizations\Enums\OrgRole;

/**
 * /app/invitations/{token}: the invited member accepts or declines.
 * Only the member signed in with the invited, verified address can see it.
 */
class InvitationsController
{
    public function show(Request $request, string $token, ManageRepresentatives $reps): Response
    {
        $invitation = $reps->findByToken($token, $request->user());

        return Inertia::render('App/Invitations/Show', [
            'token' => $token,
            'invitation' => [
                'organization' => $invitation->organization->official_name,
                'public_url' => $invitation->organization->isPublic() ? route('organizations.show', $invitation->organization->slug) : null,
                'role' => OrgRole::from($invitation->role)->label(),
                'inviter' => $invitation->inviter?->name,
                'expires_at' => $invitation->expires_at->toFormattedDateString(),
            ],
        ]);
    }

    public function accept(Request $request, string $token, ManageRepresentatives $reps): RedirectResponse
    {
        $invitation = $reps->findByToken($token, $request->user());
        $reps->accept($invitation, $request->user());

        return redirect()->route('app.org.show', $invitation->organization)->with('success', 'You are now a representative of '.$invitation->organization->official_name.'.');
    }

    public function decline(Request $request, string $token, ManageRepresentatives $reps): RedirectResponse
    {
        $reps->decline($reps->findByToken($token, $request->user()), $request->user());

        return redirect()->route('app.organizations.index')->with('success', 'Invitation declined.');
    }
}
