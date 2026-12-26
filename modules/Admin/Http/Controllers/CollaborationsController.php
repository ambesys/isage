<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Networking\Models\CollaborationRequest;
use Modules\Networking\Services\Collaborations;

/** Collaboration requests that wait for a check, and those that are online. Not the staff member's own. */
class CollaborationsController
{
    private const SHOW = ['pending', 'open', 'returned'];

    public function __construct(private readonly Collaborations $collaborations) {}

    public function index(Request $request): Response
    {
        $show = in_array($request->query('show'), self::SHOW, true) ? $request->query('show') : 'pending';
        $of = fn (string $status) => CollaborationRequest::query()->where('user_id', '!=', $request->user()->id)
            ->when($status === 'open', fn ($q) => $q->running(), fn ($q) => $q->where('status', $status));

        return Inertia::render('Admin/Collaborations/Index', [
            'show' => $show,
            'counts' => collect(self::SHOW)->mapWithKeys(fn (string $s) => [$s => $of($s)->count()]),
            'posts' => $of($show)->with(['author', 'subjects'])->orderBy('id', $show === 'pending' ? 'asc' : 'desc')->paginate(20)->withQueryString()
                ->through(fn (CollaborationRequest $p) => [
                    'id' => $p->ulid,
                    'version' => $p->fingerprint(),
                    'type' => CollaborationRequest::TYPES[$p->type],
                    'title' => $p->title,
                    'description' => $p->description,
                    'expertise' => $p->expertise,
                    'details' => implode(' · ', array_filter([$p->subjects->pluck('name')->join(', '), $p->place(), $p->deadline ? 'Until '.$p->deadline->toFormattedDateString() : null, $p->visibility->label()])),
                    'author' => ['name' => $p->author->name, 'ulid' => $p->author->ulid],
                    'note' => $p->staff_note,
                    'on' => $p->updated_at->toFormattedDateString(),
                ]),
            'canAct' => $request->user()->can('moderation.act'),
        ]);
    }

    public function accept(Request $request, string $ulid): RedirectResponse
    {
        $this->collaborations->accept($this->post($request, $ulid), $request->user(), $request->string('version')->toString());

        return back()->with('success', 'The request is online. The author has been told.');
    }

    public function return(Request $request, string $ulid): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:1000']], ['note.required' => 'Explain to the author what to change.']);
        $this->collaborations->return($this->post($request, $ulid), $request->user(), $request->string('version')->toString(), $data['note']);

        return back()->with('success', 'Returned. The author has been told and can change it.');
    }

    private function post(Request $request, string $ulid): CollaborationRequest
    {
        return CollaborationRequest::query()->with('author')->where('user_id', '!=', $request->user()->id)->where('ulid', $ulid)->firstOrFail();
    }
}
