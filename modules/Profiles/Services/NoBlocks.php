<?php

namespace Modules\Profiles\Services;

use Modules\Profiles\Contracts\BlockChecker;

/** Default when the Networking module is not installed. */
class NoBlocks implements BlockChecker
{
    public function hiddenFrom(int $userId): array
    {
        return [];
    }

    public function has(int $blockerId, int $blockedId): bool
    {
        return false;
    }
}
