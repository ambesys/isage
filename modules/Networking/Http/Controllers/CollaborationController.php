<?php

namespace Modules\Networking\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Integrations\Models\SubjectArea;
use Modules\Networking\Models\CollaborationReply;
use Modules\Networking\Models\CollaborationRequest;
use Modules\Networking\Services\CollaborationReplies;
use Modules\Networking\Services\Collaborations;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Shared\Enums\Visibility;
use Symfony\Component\Intl\Countries;

/** The member's own collaboration requests. */
class CollaborationController
{
    public function __construct(private readonly Collaborations $collaborations, private readonly CollaborationReplies $replies) {}

    public function index(Request $request): Response
    {
        return Inertia::render('App/Collaborations/Index', [
            'hidden' => $this->hidden($request),
            'posts' => CollaborationRequest::query()->withCount(['replies', 'replies as unanswered_count' => fn ($q) => $q->where('status', 'sent')])
                ->where('user_id', $request->user()->id)->orderByDesc('id')->paginate(20)->withQueryString()
                ->through(fn (CollaborationRequest $p) => [
                    'id' => $p->ulid,
                    'title' => $p->title,
                    'type' => CollaborationRequest::TYPES[$p->type],
                    'state' => $p->state(),
                    'note' => $p->status === 'returned' ? $p->staff_note : null,
                    'until' => $p->isRunning() ? $p->expires_at?->toFormattedDateString() : null,
                    'url' => $p->isRunning() ? $p->url() : null,
                    'replies' => (int) $p->getAttribute('replies_count'),
                    'unanswered' => (int) $p->getAttribute('unanswered_count'),
                ]),
            'sent' => CollaborationReply::query()->with('post')->where('user_id', $request->user()->id)->orderByDesc('id')->paginate(20, pageName: 'sent')->withQueryString()
                ->through(function (CollaborationReply $r) use ($request): array {
                    $author = $this->replies->seenBy($request->user(), $r->post->user_id);

                    return [
                        'id' => $r->ulid,
                        'title' => $r->post->title,
                        'author' => $author?->display_name,
                        'url' => $author?->publicUrl(),
                        'message' => $r->message,
                        'status' => $r->status,
                        'email' => $r->status === 'accepted' ? $author?->user->email : null,
                    ];
                }),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        if ($this->hidden($request)) {
            return back()->withErrors(['post' => 'Make your profile visible to members first, so that others can see who is asking.']);
        }

        return $this->saved($this->collaborations->post($request->user(), $data, $request->input('subjects', [])));
    }

    public function edit(Request $request, string $ulid): Response
    {
        return $this->form($request, $this->own($request, $ulid));
    }

    public function update(Request $request, string $ulid): RedirectResponse
    {
        $post = $this->own($request, $ulid);

        return $this->saved($this->collaborations->change($post, $request->user(), $this->validated($request, $post), $request->input('subjects', [])));
    }

    public function close(Request $request, string $ulid): RedirectResponse
    {
        $this->collaborations->close($this->own($request, $ulid));

        return back()->with('success', 'Closed. Nobody else sees the request now.');
    }

    public function reopen(Request $request, string $ulid): RedirectResponse
    {
        $post = $this->own($request, $ulid);
        $this->collaborations->reopen($post, $request->user());

        return $this->saved($post);
    }

    public function destroy(Request $request, string $ulid): RedirectResponse
    {
        $this->own($request, $ulid)->delete();

        return redirect()->route('app.network.collaborations')->with('success', 'Request deleted.');
    }

    private function own(Request $request, string $ulid): CollaborationRequest
    {
        return CollaborationRequest::query()->where('user_id', $request->user()->id)->where('ulid', $ulid)->firstOrFail();
    }

    private function hidden(Request $request): bool
    {
        $profile = IndividualProfile::query()->where('user_id', $request->user()->id)->firstOrFail();

        return $profile->hidden_at !== null || ! in_array($profile->visibility, [Visibility::Public, Visibility::Members], true);
    }

    private function saved(CollaborationRequest $post): RedirectResponse
    {
        return redirect()->route('app.network.collaborations')->with('success', match ($post->state()) {
            'open' => 'Your request is online.',
            'pending' => 'Thank you. Our staff check your first request before it appears. We tell you when they are done.',
            default => 'Saved.',
        });
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?CollaborationRequest $post = null): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(CollaborationRequest::TYPES))],
            'title' => ['required', 'string', 'min:10', 'max:150'],
            'description' => ['required', 'string', 'min:50', 'max:3000'],
            'expertise' => ['nullable', 'string', 'max:500'],
            'mode' => ['required', Rule::in(array_keys(CollaborationRequest::MODES))],
            'country_code' => ['nullable', Rule::in(Countries::getCountryCodes())],
            'deadline' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+1 year'],
            'visibility' => ['required', Rule::in(['public', 'members'])],
            'subjects' => ['required', 'array', 'min:1', 'max:'.Collaborations::MAX_SUBJECTS],
            'subjects.*' => ['string', 'max:191'],
        ] + ($post === null ? ['adult' => ['accepted']] : []), ['adult.accepted' => 'You can post a request only if you are 18 or over.', 'subjects.required' => 'Choose at least one subject.', 'type.required' => 'Choose what you are looking for.', 'mode.required' => 'Choose how you want to work together.', 'deadline.before' => 'Choose a deadline within a year.']);
        unset($data['subjects'], $data['adult']);

        return $data;
    }

    private function form(Request $request, ?CollaborationRequest $post): Response
    {
        return Inertia::render('App/Collaborations/Form', [
            'post' => $post === null ? null : $post->only(['type', 'title', 'description', 'expertise', 'mode', 'country_code']) + [
                'id' => $post->ulid,
                'deadline' => $post->deadline?->toDateString(),
                'visibility' => $post->visibility->value,
                'subjects' => $post->subjects()->with('parent.parent.parent')->get()->map(fn (SubjectArea $s) => $s->option()),
                'note' => $post->status === 'returned' ? $post->staff_note : null,
            ],
            'hidden' => $this->hidden($request),
            'types' => CollaborationRequest::TYPES,
            'modes' => CollaborationRequest::MODES,
            'countries' => Countries::getNames(),
            'maxSubjects' => Collaborations::MAX_SUBJECTS,
            'daysOpen' => Collaborations::DAYS_OPEN,
        ]);
    }
}
