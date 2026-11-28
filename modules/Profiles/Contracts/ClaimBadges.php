<?php

namespace Modules\Profiles\Contracts;

/**
 * Per-item verification badges (never a single generic "verified" tick).
 * Bound by the Verification module; Profiles ships a no-op default.
 */
interface ClaimBadges
{
    /**
     * @param  array<int, int>  $itemIds
     * @return array<int, array<int, string>> item id => badge texts
     */
    public function forItems(string $section, array $itemIds): array;

    /** Highest approved level for the profile header, e.g. "Affiliation confirmed". */
    public function summary(int $userId): string;
}
