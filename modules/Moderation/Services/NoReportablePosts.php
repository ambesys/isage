<?php

namespace Modules\Moderation\Services;

use Modules\Identity\Models\User;
use Modules\Moderation\Contracts\ReportablePosts;

/** Used when no module has posts. */
class NoReportablePosts implements ReportablePosts
{
    public function find(string $ulid, int $authorId, User $viewer): ?array
    {
        return null;
    }
}
