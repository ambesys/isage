<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Publications\Actions\PublicationReports;
use Modules\Publications\Models\PublicationReport;

/** Problems that members reported on publication pages. */
class PublicationReportsController
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Publications/Reports', [
            'reports' => PublicationReport::query()->with(['publication', 'claim.user', 'claim.author', 'reporter'])->where('status', 'open')->oldest('id')->paginate(25)
                ->through(fn (PublicationReport $r) => [
                    'ulid' => $r->ulid,
                    'kind' => PublicationReport::KINDS[$r->kind],
                    'message' => $r->message,
                    'since' => $r->created_at->toFormattedDateString(),
                    'reporter' => $r->reporter->name,
                    'title' => $r->publication->title,
                    'link' => $r->publication->link(),
                    'source' => $r->publication->isTyped() ? null : $r->publication->source,
                    'member' => $r->claim ? ['name' => $r->claim->user->name, 'ulid' => $r->claim->user->ulid, 'listed_as' => $r->claim->author->name, 'confirmed' => $r->claim->status === 'confirmed'] : null,
                    'conflict' => PublicationReports::conflict($r, $request->user()),
                ]),
        ]);
    }

    public function dismiss(Request $request, PublicationReport $report, PublicationReports $reports): RedirectResponse
    {
        $reports->dismiss($report, $request->user(), $this->note($request));

        return back()->with('success', 'Report closed. The member who sent it has been told.');
    }

    public function refresh(Request $request, PublicationReport $report, PublicationReports $reports): RedirectResponse
    {
        $reports->refresh($report, $request->user());

        return back()->with('success', 'Details updated from the registry.');
    }

    public function hide(Request $request, PublicationReport $report, PublicationReports $reports): RedirectResponse
    {
        $reports->hide($report, $request->user(), $this->note($request));

        return back()->with('success', 'Entry hidden. Both members have been told.');
    }

    private function note(Request $request): string
    {
        return $request->validate(['note' => ['required', 'string', 'min:5', 'max:500']], ['note.required' => 'Write a short reason.'])['note'];
    }
}
