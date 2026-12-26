<?php

namespace Modules\Profiles\Services;

use Modules\Profiles\Contracts\ProfilePublications;

class NoPublications implements ProfilePublications
{
    public function forProfile(int $userId): array
    {
        return [];
    }

    public function subjects(int $userId): array
    {
        return [];
    }

    public function citations(int $userId): ?array
    {
        return null;
    }

    public function total(int $userId): int
    {
        return 0;
    }
}
