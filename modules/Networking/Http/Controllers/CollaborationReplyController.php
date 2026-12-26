<?php

namespace Modules\Networking\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Networking\Models\CollaborationReply;
use Modules\Networking\Models\CollaborationRequest;
use Modules\Networking\Services\CollaborationReplies;
use Modules\Networking\Services\Collaborations;

class CollaborationReplyController
{
    public function __construct(private readonly CollaborationReplies $replies, private readonly Collaborations $collaborations) {}

    public function create(Request $request, string $ulid): Response|RedirectResponse
    {
        $post = $this->visible($request, $ulid);
        if ($post->user_id === $request->user()->id) {
            return redirect()->route('app.network.collaborations.replies', $post->ulid);
        }
        if (CollaborationReply::query()->where('collaboration_request_id', $post->id)->where('user_id', $request->user()->id)->exists()) {
            return redirect()->route('app.network.collaborations');
        }

        return Inertia::render('App/Collaborations/Reply', [
            'post' => ['id' => $post->ulid, 'title' => $post->title, 'author' => $post->profile?->display_name],
            'email' => $request->user()->email,
            'obstacle' => $this->replies->obstacle($request->user(), $post),
        ]);
    }

    public function store(Request $request, string $ulid): RedirectResponse
    {
        $post = $this->visible($request, $ulid);
        $data = $request->validate(['message' => ['required', 'string', 'min:20', 'max:1500'], 'adult' => ['accepted']], ['adult.accepted' => 'You can reply only if you are 18 or over.']);
        $this->replies->send($request->user(), $post, $data['message']);

        return redirect()->route('app.network.collaborations')->with('success', 'Sent. We tell you when the author answers.');
    }

    /** All replies to one of the member's own requests. */
    public function index(Request $request, string $ulid): Response
    {
        $user = $request->user();
        $post = CollaborationRequest::query()->where('user_id', $user->id)->where('ulid', $ulid)->firstOrFail();

        return Inertia::render('App/Collaborations/Replies', [
            'post' => ['id' => $post->ulid, 'title' => $post->title, 'url' => $post->isRunning() ? $post->url() : null, 'returned' => $post->status === 'returned'],
            'replies' => CollaborationReply::query()->where('collaboration_request_id', $post->id)->where('status', '!=', 'withdrawn')->orderByRaw("status = 'sent' desc")->orderByDesc('id')->paginate(20)
                ->through(function (CollaborationReply $r) use ($user): array {
                    $profile = $this->replies->seenBy($user, $r->user_id);

                    return [
                        'id' => $r->ulid,
                        'name' => $profile?->display_name,
                        'username' => $profile?->username,
                        'headline' => $profile?->headline,
                        'message' => $profile === null ? null : $r->message,
                        'status' => $r->status,
                        'email' => $r->status === 'accepted' ? $profile?->user->email : null,
                        'on' => $r->created_at->toFormattedDateString(),
                    ];
                }),
            'email' => $user->email,
        ]);
    }

    public function accept(Request $request, string $ulid): RedirectResponse
    {
        return $this->answer($request, $ulid, true, 'Accepted. You now see each other\'s e-mail address.');
    }

    public function decline(Request $request, string $ulid): RedirectResponse
    {
        return $this->answer($request, $ulid, false, 'Declined. We tell them politely, without a reason.');
    }

    public function destroy(Request $request, string $ulid): RedirectResponse
    {
        $done = $this->replies->withdraw($request->user(), $ulid);

        return redirect()->route('app.network.collaborations')->with(...$done ? ['success', 'Reply withdrawn.'] : ['error', 'This reply was already answered.']);
    }

    private function answer(Request $request, string $ulid, bool $yes, string $message): RedirectResponse
    {
        $reply = CollaborationReply::query()->with(['post', 'sender'])->where('ulid', $ulid)->whereHas('post', fn ($q) => $q->where('user_id', $request->user()->id))->firstOrFail();
        $done = $this->replies->answer($request->user(), $reply, $yes);

        return redirect()->route('app.network.collaborations.replies', $reply->post->ulid)->with(...$done ? ['success', $message] : ['error', 'This reply cannot be answered now.']);
    }

    private function visible(Request $request, string $ulid): CollaborationRequest
    {
        return $this->collaborations->visibleTo($request->user())->with(['author', 'profile'])->where('ulid', $ulid)->firstOrFail();
    }
}
