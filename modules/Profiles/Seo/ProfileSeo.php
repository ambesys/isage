<?php

namespace Modules\Profiles\Seo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfileLink;
use Modules\Profiles\Services\ProfileSubjects;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;
use Modules\Shared\Contracts\ActiveMemberships;

/**
 * What search engines may know about a member: never more than a visitor who
 * is not signed in sees, whoever is looking at the page.
 */
class ProfileSeo
{
    /** Shorter profiles say too little to be a useful search result. */
    private const MIN_BIO = 200;

    private const MIN_AGE_DAYS = 7;

    /** Statuses that mean someone checked the link (docs/PRODUCT_REQUIREMENTS.md 6.5). */
    private const CHECKED = ['verified', 'staff_reviewed'];

    public function __construct(private readonly ProfileVisibility $visibility, private readonly ActiveMemberships $memberships) {}

    /** docs/SEO_IMPLEMENTATION_PLAN.md §3. The member's own choice comes first. */
    public function indexable(IndividualProfile $profile): bool
    {
        return $this->missing($profile) === [];
    }

    /** @return array<int, string> why search engines may not list the profile; empty when they may */
    public function missing(IndividualProfile $profile): array
    {
        $user = $profile->user;
        $closed = match (true) {
            ! $user->preferences->indexing_opt_in => 'opted_out',
            $user->is_demo => 'test',
            ! $this->sees($profile) => 'hidden',
            $user->created_at->gt(now()->subDays(self::MIN_AGE_DAYS)) => 'new',
            ! $this->memberships->has($user->id) => 'membership',
            default => null,
        };
        if ($closed !== null) {
            return [$closed];
        }
        $facts = $this->facts($profile);

        return array_keys(array_filter([
            'headline' => blank($profile->headline),
            'country' => blank($profile->country_code),
            'role' => $facts['role'] === null,
            'topics' => $facts['topics'] === [],
            'work_or_bio' => $facts['work'] === null && mb_strlen((string) $facts['bio']) < self::MIN_BIO,
        ]));
    }

    /** @return array{title: string, description: string, image: string|null, jsonLd: array<int, array<string, mixed>>} */
    public function describe(IndividualProfile $profile): array
    {
        $name = $profile->display_name;
        if (! $this->sees($profile)) {
            return ['title' => $name, 'description' => 'Academic profile on '.brand('name').'.', 'image' => null, 'jsonLd' => []];
        }

        $facts = $this->facts($profile);
        $work = $facts['work'];
        $position = $work ? trim($work->position_title.($this->employer($work) !== null ? ' at '.$this->employer($work) : '')) : null;
        $location = implode(', ', array_filter([$profile->city, $profile->countryName()]));
        $summary = array_filter([
            $position ?: $profile->headline ?: $facts['role'],
            $facts['topics'] !== [] ? 'Works on '.implode(', ', array_slice($facts['topics'], 0, 3)) : null,
            $location !== '' ? $location : null,
        ]);

        return [
            'title' => Str::limit($name.(($about = $position ?: $profile->headline) ? ' – '.$about : ''), 110),
            'description' => Str::limit($name.': '.implode('. ', [...$summary, 'Academic profile on '.brand('name')]).'.', 200),
            'image' => $profile->photo?->url(),
            'jsonLd' => [[
                '@type' => 'ProfilePage',
                '@id' => $profile->publicUrl(),
                'url' => $profile->publicUrl(),
                'dateCreated' => $profile->created_at?->toIso8601String(),
                'mainEntity' => [
                    '@type' => 'Person',
                    '@id' => $profile->publicUrl().'#person',
                    'name' => $name,
                    'url' => $profile->publicUrl(),
                    'image' => $profile->photo?->url(),
                    'description' => $profile->headline,
                    'jobTitle' => $work->position_title ?? $facts['role'],
                    'affiliation' => $work && $this->employer($work) !== null ? [
                        '@type' => 'Organization',
                        'name' => $this->employer($work),
                        'url' => $work->organization?->isPublic() ? route('organizations.show', $work->organization->slug) : null,
                    ] : null,
                    'knowsAbout' => $facts['topics'],
                    'sameAs' => $this->sameAs($profile),
                ],
            ]],
        ];
    }

    private function sees(IndividualProfile $profile, ?string $section = null): bool
    {
        $visitor = ViewerContext::preview('public');

        return $section === null ? $this->visibility->canViewProfile($visitor, $profile) : $this->visibility->canViewSection($visitor, $profile, $section);
    }

    /** @return array{role: string|null, bio: string|null, work: OrganizationAffiliation|null, topics: array<int, string>} */
    private function facts(IndividualProfile $profile): array
    {
        $id = $profile->user_id;

        return [
            'role' => $this->sees($profile, 'roles') ? $profile->user->primaryRole()?->name : null,
            'bio' => $this->sees($profile, 'about') ? $profile->bio : null,
            'work' => $this->sees($profile, 'affiliations')
                ? OrganizationAffiliation::query()->with('organization')->where('user_id', $id)->where('is_current', true)->orderBy('sort_order')->orderByDesc('id')->first() : null,
            'topics' => array_values(array_unique([
                ...($this->sees($profile, 'subjects') ? ProfileSubjects::for($id)->pluck('name')->all() : []),
                ...($this->sees($profile, 'interests') ? DB::table('profile_research_interests')->join('research_interests', 'research_interests.id', '=', 'research_interest_id')
                    ->where('user_id', $id)->orderBy('profile_research_interests.sort_order')->pluck('name')->all() : []),
            ])),
        ];
    }

    private function employer(OrganizationAffiliation $work): ?string
    {
        return $work->organization->official_name ?? $work->organization_name_text;
    }

    /** @return array<int, string> */
    private function sameAs(IndividualProfile $profile): array
    {
        if (! $this->sees($profile, 'links')) {
            return [];
        }
        $types = IdentifierTypes::person();

        return ProfileLink::query()->where('user_id', $profile->user_id)->whereIn('status', self::CHECKED)->orderBy('sort_order')->get()
            ->filter(fn (ProfileLink $l) => $this->visibility->canViewEntry(ViewerContext::preview('public'), $l->visibility))
            ->map(fn (ProfileLink $l) => $types->url($l->type, $l->value))->filter()->values()->all();
    }
}
