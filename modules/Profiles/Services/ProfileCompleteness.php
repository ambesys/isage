<?php

namespace Modules\Profiles\Services;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfessionalExperience;
use Modules\Profiles\Models\ProfileLink;

/**
 * Profile completeness (0–100) and the checklist shown on the dashboard.
 * Only the member sees them. Staff do not, and nothing else uses the score.
 */
class ProfileCompleteness
{
    /** @return array<int, array{key: string, label: string, done: bool, weight: int, href: string}> */
    public function checklist(IndividualProfile $profile): array
    {
        $userId = $profile->user_id;

        // "Independent" is a complete answer: nobody needs an institution (PRD, independent scholars).
        $independent = User::query()->whereKey($userId)->whereHas('academicRoles', fn ($q) => $q->where('code', 'independent_researcher'))->exists();

        $items = [
            ['key' => 'headline', 'label' => 'Add a professional headline', 'done' => filled($profile->headline), 'weight' => 10],
            ['key' => 'bio', 'label' => 'Write a short bio (100+ characters)', 'done' => mb_strlen((string) $profile->bio) >= 100, 'weight' => 15],
            ['key' => 'photo', 'label' => 'Upload a profile photo', 'done' => $profile->photo_media_id !== null, 'weight' => 10],
            ['key' => 'country', 'label' => 'Add your country', 'done' => filled($profile->country_code), 'weight' => 10],
            ['key' => 'affiliation', 'label' => 'Add your current affiliation or experience', 'done' => $independent || OrganizationAffiliation::query()->where('user_id', $userId)->exists() || ProfessionalExperience::query()->where('user_id', $userId)->exists(), 'weight' => 20],
            ['key' => 'interests', 'label' => 'Add research interests', 'done' => DB::table('profile_research_interests')->where('user_id', $userId)->exists(), 'weight' => 15],
            ['key' => 'qualification', 'label' => 'Add an academic qualification', 'done' => AcademicQualification::query()->where('user_id', $userId)->exists(), 'weight' => 10],
            ['key' => 'links', 'label' => 'Link an account, such as Google Scholar, ORCID or LinkedIn', 'done' => ProfileLink::query()->where('user_id', $userId)->exists(), 'weight' => 10],
        ];

        // "add" opens the empty form of that list.
        $place = ['headline' => 'basics#h-basics', 'bio' => 'basics#h-basics', 'photo' => 'basics#h-photo', 'country' => 'basics#h-basics', 'affiliation' => 'affiliations?add=affiliations#affiliations', 'interests' => 'basics#h-interests', 'qualification' => 'affiliations?add=qualifications#qualifications', 'links' => 'linked-ids#links'];

        return array_map(fn (array $item) => $item + ['href' => '/app/profile/'.$place[$item['key']]], $items);
    }

    public function refresh(IndividualProfile $profile): int
    {
        $score = collect($this->checklist($profile))->where('done', true)->sum('weight');
        $profile->forceFill(['completeness_score' => min(100, $score)])->saveQuietly();

        return $score;
    }
}
