<?php

namespace Modules\Profiles\Contracts;

/** The publications section of a profile. Bound by the Publications module; Profiles ships an empty default. */
interface ProfilePublications
{
    /** @return array<int, array<string, mixed>> newest first, in the shape of other profile items */
    public function forProfile(int $userId): array;

    public function total(int $userId): int;

    /** @return array<int, array{slug: string, name: string, path: string}> what the member's publications are mostly about */
    public function subjects(int $userId): array;
}
