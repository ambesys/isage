<?php

namespace Modules\Moderation\Contracts;

use Modules\Identity\Models\User;

/** Posts that a member can report together with their author. Answered by the module that owns the posts. */
interface ReportablePosts
{
    /** @return array{title: string, text: string}|null null when this viewer cannot see such a post by this author */
    public function find(string $ulid, int $authorId, User $viewer): ?array;
}
