<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\RorUpdateProposal;
use Modules\Organizations\Ror\DecideRorProposal;
use Modules\Organizations\Ror\RorFields;

/** Changes in ROR that staff must look at (docs/INTEGRATION_SPECIFICATION.md §3). */
class RorUpdatesController
{
    public function index(RorDirectory $directory): Response
    {
        $ror = function (string $id) use ($directory): array {
            $record = $directory->find($id);

            return ['id' => $id, 'name' => $record?->name, 'status' => $record->status ?? 'not in ROR', 'place' => implode(', ', array_filter([$record?->city, $record?->country_code]))];
        };

        return Inertia::render('Admin/Organizations/RorUpdates', [
            'proposals' => RorUpdateProposal::query()->pending()->forStaff()->whereHas('organization')->with('organization')->oldest('id')->paginate(25)
                ->through(fn (RorUpdateProposal $p) => [
                    'ulid' => $p->ulid,
                    'kind' => $p->kind,
                    'organization' => $p->organization->official_name,
                    'public_url' => $p->organization->isPublic() ? route('organizations.show', $p->organization->slug) : null,
                    'unanswered' => $p->escalated_at !== null,
                    'claimed' => $p->organization->isClaimed(),
                    'since' => $p->asked_at?->toFormattedDateString(),
                    'from' => $p->kind === 'fields' ? null : $ror($p->changes['from']),
                    'to' => $p->kind === 'moved' ? $ror($p->changes['to']) : null,
                    'candidates' => array_map($ror, $p->kind === 'successor' ? $p->changes['candidates'] : []),
                    'fields' => $p->kind === 'fields' ? RorFields::describe($p->changes) : [],
                ]),
            // ROR's version next to the page's own, where someone chose to keep the page as it is.
            'differences' => Organization::query()->differsFromRor()->with(['rorProposals' => fn ($q) => $q->where('kind', 'fields')->whereNotNull('decided_at')->latest('decided_at')])
                ->orderBy('official_name')->paginate(25, pageName: 'differences')
                ->through(fn (Organization $o) => [
                    'ulid' => $o->ulid,
                    'organization' => $o->official_name,
                    'public_url' => $o->isPublic() ? route('organizations.show', $o->slug) : null,
                    'decided' => $o->rorProposals->first()?->decided_at?->toFormattedDateString(),
                    'fields' => RorFields::describe(RorFields::differences($o)),
                ]),
        ]);
    }

    public function decide(Request $request, RorUpdateProposal $proposal, DecideRorProposal $decide): RedirectResponse
    {
        abort_unless($proposal->isForStaff(), 404);
        $user = $request->user();

        if ($proposal->kind === 'fields') {
            $data = $request->validate(['accept' => ['present', 'array'], 'accept.*' => [Rule::in(array_keys($proposal->changes))]]);
            $decide->fields($proposal, $user, $data['accept']);
        } elseif ($proposal->kind === 'successor') {
            $data = $request->validate(['successor' => ['present', 'nullable', 'string', 'max:64']]);
            $decide->successor($proposal, $user, $data['successor']);
        } else {
            $decide->acknowledge($proposal, $user);
        }

        return back()->with('success', 'Decision saved.');
    }
}
