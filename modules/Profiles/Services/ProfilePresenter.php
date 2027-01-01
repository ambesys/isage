<?php

namespace Modules\Profiles\Services;

use Illuminate\Support\Facades\DB;
use Modules\Profiles\Contracts\ClaimBadges;
use Modules\Profiles\Contracts\ProfilePublications;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\ProfileItem;
use Modules\Profiles\Models\ProfileLink;
use Modules\Profiles\Support\ProfileIcons;
use Modules\Profiles\Support\ProfileSections;
use Modules\Profiles\Support\ViewerContext;

/**
 * Builds the data for a profile page as seen by a given viewer. Sections the
 * viewer may not see are never loaded into the output at all.
 */
class ProfilePresenter
{
    public function __construct(
        private readonly ProfileVisibility $visibility,
        private readonly ProfileItems $items,
        private readonly ClaimBadges $badges,
        private readonly ProfilePublications $publications,
    ) {}

    /** Sections whose items can carry claim-specific verification badges. */
    public const VERIFIABLE_SECTIONS = ['affiliations', 'experience', 'qualifications', 'certifications'];

    /** @return array<string, mixed> */
    public function present(IndividualProfile $profile, ViewerContext $viewer): array
    {
        $profile->loadMissing(['user.academicRoles', 'photo', 'sectionVisibility']);
        $can = fn (string $section) => $this->visibility->canViewSection($viewer, $profile, $section);

        $sections = [];
        foreach (ProfileSections::SECTIONS as $key => $label) {
            if (! $can($key)) {
                continue;
            }

            $content = match (true) {
                $key === 'about' => $profile->bio ? ['text' => $profile->bio] : null,
                $key === 'roles' => ($roles = $profile->user->academicRoles)->isNotEmpty() ? ['list' => $roles->pluck('name')->all(), 'icons' => $roles->map(fn ($role) => ProfileIcons::role($role->role_group))->all()] : null,
                $key === 'interests' => ($interests = $this->interests($profile->user_id)) ? ['tags' => $interests] : null,
                $key === 'subjects' => ($subjects = ProfileSubjects::for($profile->user_id)->pluck('name')->all()) ? ['tags' => $subjects] : null,
                $key === 'publications' => $this->publicationList($profile->user_id),
                ProfileSections::isItemSection($key) => ($rows = $this->itemSummaries($profile->user_id, $key, $viewer)) ? ['items' => $rows] : null,
                default => null,
            };

            if ($content !== null) {
                $sections[] = ['key' => $key, 'label' => $label, 'icon' => ProfileIcons::section($key), 'visibility' => $profile->visibilityFor($key)->value] + $content;
            }
        }

        $primaryRole = $profile->user->primaryRole()?->name;

        return [
            'profile' => $profile,
            'name' => $profile->display_name,
            'headline' => $profile->headline,
            'primary_role' => $can('roles') ? $primaryRole : null,
            'location' => implode(', ', array_filter([$profile->city, $profile->countryName()])),
            'photo_url' => $profile->photo?->url(),
            'sections' => $sections,
            'viewer' => $viewer,
            'member_since' => $profile->user->created_at->format('F Y'),
            'citations' => $can('publications') ? $this->publications->citations($profile->user_id) : null,
            'verification_summary' => $this->badges->summary($profile->user_id),
        ];
    }

    /** @return array{items: array<int, array<string, mixed>>, note: string|null}|null */
    private function publicationList(int $userId): ?array
    {
        $items = $this->publications->forProfile($userId);
        $more = $this->publications->total($userId) - count($items);

        return $items === [] ? null : ['items' => $items, 'note' => $more > 0 ? "The newest are shown. This member lists {$more} more." : null];
    }

    /** @return array<int, string> */
    private function interests(int $userId): array
    {
        return DB::table('profile_research_interests')
            ->join('research_interests', 'research_interests.id', '=', 'profile_research_interests.research_interest_id')
            ->where('user_id', $userId)
            ->orderBy('profile_research_interests.sort_order')
            ->pluck('research_interests.name')
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function itemSummaries(int $userId, string $section, ViewerContext $viewer): array
    {
        $model = ProfileSections::model($section);

        $items = $model::query()->where('user_id', $userId)->orderBy('sort_order')->orderByDesc('id')->get()
            ->filter(fn (ProfileItem $item) => ! $item instanceof ProfileLink || (! $item->isHidden() && $this->visibility->canViewEntry($viewer, $item->visibility)))->values();
        $verifiable = in_array($section, self::VERIFIABLE_SECTIONS, true);
        $badges = $verifiable || $section === 'links' ? $this->badges->forItems($section, $items->modelKeys()) : [];

        return $items->map(fn ($item) => $this->items->summary($item, $section) + [
            'badges' => $badges[$item->getKey()] ?? [],
            'self_reported' => $verifiable && empty($badges[$item->getKey()]),
            'check_url' => $viewer->isOwner && isset(ProfileEditor::CHECKS[$section]) && empty($badges[$item->getKey()])
                ? route('app.verification.create', ['type' => ProfileEditor::CHECKS[$section], 'target' => $item->getAttribute('ulid')]) : null,
        ])->all();
    }
}
