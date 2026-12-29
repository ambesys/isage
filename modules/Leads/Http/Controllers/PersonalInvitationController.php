<?php

namespace Modules\Leads\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Leads\Services\PersonalInvitations;

/** Opens a member's link: remembers who invited until sign-up, in the session only. */
class PersonalInvitationController
{
    public function __invoke(Request $request, PersonalInvitations $invitations, string $code): RedirectResponse
    {
        $inviter = $invitations->inviter($code);
        if ($inviter !== null && $request->user() === null) {
            $request->session()->put(PersonalInvitations::SESSION_KEY, ['by' => $inviter->id, 'name' => $inviter->name]);
        }

        // An old or mistyped link still leads to the right page.
        return redirect('/join')->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store, private']);
    }
}
