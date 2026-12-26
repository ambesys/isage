<?php

namespace Modules\Networking\Services;

use Modules\Identity\Models\User;
use Modules\Moderation\Contracts\ReportablePosts;

class ReportableCollaborations implements ReportablePosts
{
    public function __construct(private readonly Collaborations $collaborations) {}

    public function find(string $ulid, int $authorId, User $viewer): ?array
    {
        $post = $this->collaborations->visibleTo($viewer)->where('ulid', $ulid)->where('user_id', $authorId)->first();

        return $post === null ? null : ['title' => $post->title, 'text' => implode("\n\n", array_filter([$post->description, $post->expertise]))];
    }
}
