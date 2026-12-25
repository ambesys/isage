<?php

namespace Modules\Profiles\Services;

use Modules\Profiles\Contracts\ClaimBadges;

class NoClaimBadges implements ClaimBadges
{
    public function forItems(string $section, array $itemIds): array
    {
        return [];
    }

    public function summary(int $userId): string
    {
        return 'Registered member';
    }
}
