<?php

namespace Modules\Verification\Services;

use Modules\Profiles\Contracts\ClaimBadges;
use Modules\Profiles\Support\ProfileSections;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Models\VerificationClaim;

/**
 * Badges are derived per claim, never per user (docs/DATABASE_DESIGN.md §4).
 */
class ApprovedClaimBadges implements ClaimBadges
{
    public function forItems(string $section, array $itemIds): array
    {
        $types = array_values(array_filter(ClaimType::cases(), fn (ClaimType $t) => $t->profileSection() === $section));
        if ($types === [] || $itemIds === []) {
            return [];
        }

        $model = ProfileSections::model($section);

        return VerificationClaim::query()->approvedNow()
            ->where('claimable_type', (new $model)->getMorphClass())->whereIn('claimable_id', $itemIds)
            ->whereIn('claim_type', $types)->orderBy('approved_at')->get()
            ->groupBy('claimable_id')
            ->map(fn ($claims) => $claims->map(fn (VerificationClaim $c) => $c->claim_type->badge($c->method, (string) $c->approved_at?->format('M Y')))->unique()->values()->all())
            ->all();
    }

    public function summary(int $userId): string
    {
        $levels = VerificationClaim::query()->approvedNow()
            ->whereHas('request', fn ($q) => $q->where('subject_type', 'user')->where('subject_id', $userId))
            ->pluck('level')->all();

        return match (true) {
            in_array('3', $levels, true) => 'Credentials reviewed',
            in_array('2', $levels, true) => 'Affiliation confirmed',
            in_array('1', $levels, true) => 'Identity linked',
            default => 'Registered member',
        };
    }
}
