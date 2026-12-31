<?php

namespace Modules\Verification\Services;

use Modules\Identity\Support\PersonTitle;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\ProfessionalExperience;
use Modules\Shared\Contracts\CheckedTitles;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Models\VerificationClaim;

/**
 * "Dr." needs a doctorate that our staff checked, and a professor's title a present position that they checked.
 * A work e-mail or an affiliation never proves a title. It ends together with the check.
 */
class ApprovedTitles implements CheckedTitles
{
    public function for(int $userId): ?string
    {
        $title = (string) IndividualProfile::query()->where('user_id', $userId)->value('title');
        if ($title === '') {
            return null;
        }

        $items = VerificationClaim::query()->approvedNow()->with('claimable')
            ->whereIn('claim_type', [ClaimType::Degree, ClaimType::Appointment])
            ->whereHas('request', fn ($q) => $q->where('subject_type', 'user')->where('subject_id', $userId))
            ->get()->pluck('claimable');

        $rank = trim(str_replace('Dr.', '', $title));
        $holdsRank = $rank !== '' && $items->contains(fn ($item) => $item instanceof ProfessionalExperience && $item->user_id === $userId
            && $item->is_current && PersonTitle::rankOf((string) $item->title) === $rank);
        $doctor = str_contains($title, 'Dr.') && $items->contains(fn ($item) => $item instanceof AcademicQualification && $item->user_id === $userId
            && $item->degree_level === 'doctorate');

        return implode(' ', array_filter([$holdsRank ? $rank : null, $doctor ? 'Dr.' : null])) ?: null;
    }
}
