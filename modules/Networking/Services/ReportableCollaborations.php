<?php

namespace Modules\Networking\Services;

use Modules\Identity\Models\User;
use Modules\Moderation\Contracts\ReportablePosts;
use Modules\Networking\Models\CollaborationReply;

/** Collaboration requests, and replies for the member who got them. */
class ReportableCollaborations implements ReportablePosts
{
    public function __construct(private readonly Collaborations $collaborations) {}

    public function find(string $ulid, int $authorId, User $viewer): ?array
    {
        $post = $this->collaborations->visibleTo($viewer)->where('ulid', $ulid)->where('user_id', $authorId)->first();
        if ($post !== null) {
            return ['kind' => 'collaboration request', 'title' => $post->title, 'text' => implode("\n\n", array_filter([$post->description, $post->expertise])), 'url' => $post->url()];
        }

        $reply = CollaborationReply::query()->with('post')->where('ulid', $ulid)->where('user_id', $authorId)->where('status', '!=', 'withdrawn')
            ->whereHas('post', fn ($q) => $q->where('user_id', $viewer->id))->first();

        return $reply === null ? null : ['kind' => 'reply', 'title' => $reply->post->title, 'text' => $reply->message, 'url' => route('app.network.collaborations.replies', $reply->post->ulid)];
    }
}
