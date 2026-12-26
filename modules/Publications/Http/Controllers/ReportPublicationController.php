<?php

namespace Modules\Publications\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Publications\Actions\PublicationReports;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;
use Modules\Publications\Models\PublicationReport;
use Modules\Publications\Services\PublicationMembers;

/** Only for people who can open the publication page. */
class ReportPublicationController
{
    public function __construct(private readonly PublicationMembers $members) {}

    public function create(Request $request, Publication $publication): Response
    {
        $visible = $this->visible($request, $publication);

        return Inertia::render('App/Publications/Report', [
            'publication' => ['id' => $publication->short_id, 'title' => $publication->title, 'url' => $publication->publicUrl(), 'source' => $publication->isTyped() ? null : $publication->source],
            'kinds' => collect(PublicationReport::KINDS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
            'members' => $visible->where('user_id', '!=', $request->user()->id)->map(fn (PublicationClaim $c) => ['value' => $c->ulid, 'label' => $c->profile->display_name.' (listed as '.$c->author->name.')'])->values(),
        ]);
    }

    public function store(Request $request, Publication $publication, PublicationReports $reports): RedirectResponse
    {
        $visible = $this->visible($request, $publication);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(PublicationReport::KINDS))],
            'member' => ['exclude_unless:kind,not_author', 'required', Rule::in($visible->pluck('ulid'))],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ], ['member.required' => 'Choose the member.']);
        $reports->submit($request->user(), $publication, $data['kind'], $visible->firstWhere('ulid', $data['member'] ?? null), $data['message']);

        return redirect()->route('app.publications.index')->with('success', 'Thank you. Our staff will look at it and tell you the result.');
    }

    /** @return Collection<int, PublicationClaim> */
    private function visible(Request $request, Publication $publication): Collection
    {
        $visible = $this->members->visibleTo($publication, $request->user());
        abort_if($visible->isEmpty(), 404);

        return $visible;
    }
}
