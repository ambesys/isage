<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Actions\NameChanges;
use Modules\Identity\Models\NameChange;
use Modules\Publications\Models\PublicationClaim;
use Modules\Verification\Models\VerificationClaim;

/** Names that members asked us to change. The name is printed on certificates, so nobody changes it alone. */
class NameChangesController
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Members/NameChanges', [
            'requests' => NameChange::query()->with('user')->where('status', 'pending')->oldest('id')->paginate(25)
                ->through(fn (NameChange $c) => [
                    'ulid' => $c->ulid,
                    'member' => $c->user->ulid,
                    'from' => ['name' => $c->previous_name, 'latin' => $c->previous_name_latin],
                    'to' => ['name' => $c->fullName(), 'latin' => $c->name_latin],
                    'reason' => $c->reason,
                    'since' => $c->created_at->toFormattedDateString(),
                    'joined' => $c->user->created_at->toFormattedDateString(),
                    'earlier' => NameChange::query()->where('user_id', $c->user_id)->where('status', 'approved')->oldest('id')->get()
                        ->map(fn (NameChange $e) => $e->previous_name.' → '.$e->fullName().' ('.$e->decided_at?->toFormattedDateString().')'),
                    // What was already checked helps to judge whether the new name is the same person.
                    'checked' => VerificationClaim::query()->approvedNow()->whereHas('request', fn ($q) => $q->where('requester_user_id', $c->user_id))->latest('id')->limit(10)->get()
                        ->map(fn (VerificationClaim $v) => $v->claim_summary.': '.$v->badge()),
                    'listed_as' => PublicationClaim::query()->with('author')->where('user_id', $c->user_id)->where('status', 'confirmed')->limit(20)->get()
                        ->map(fn (PublicationClaim $p) => $p->author->name)->unique()->values(),
                    'own' => $c->user_id === $request->user()->id,
                ]),
        ]);
    }

    public function approve(Request $request, NameChange $change, NameChanges $names): RedirectResponse
    {
        $names->decide($change, $request->user(), true, null);

        return back()->with('success', 'Approved. The profile, certificate and card now use the new name.');
    }

    public function decline(Request $request, NameChange $change, NameChanges $names): RedirectResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'min:5', 'max:1000']], ['note.required' => 'Write a short reason. The member sees it.'])['note'];
        $names->decide($change, $request->user(), false, $note);

        return back()->with('success', 'Declined. The member has been told why.');
    }
}
