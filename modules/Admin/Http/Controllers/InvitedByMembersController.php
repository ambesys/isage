<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Leads\Services\PersonalInvitations;
use Modules\Leads\Services\ThankList;

/** Whom to thank for inviting colleagues, and who allowed us to name them. */
class InvitedByMembersController
{
    public function __invoke(Request $request, ThankList $list, PersonalInvitations $invitations): Response
    {
        $days = $request->validate(['days' => ['nullable', Rule::in(['30', '90'])]])['days'] ?? null;

        return Inertia::render('Admin/Leads/ByMembers', [
            'members' => $list->members($days === null ? null : (int) $days)->withQueryString()->through(fn (\stdClass $m) => [
                'ulid' => $m->ulid, 'name' => $m->name, 'username' => $m->username, 'joined' => (int) $m->joined, 'started' => (int) $m->started, 'may_thank' => (bool) $m->may_thank,
            ]),
            'days' => $days,
            'total' => $invitations->joined(),
            'share' => ThankList::STARTED,
        ]);
    }
}
