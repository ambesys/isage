<?php

namespace Modules\Search\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Contracts\ClaimBadges;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Search\Support\Audience;
use Modules\Search\Support\ExpertChoices;

/** What a directory shows of each person. Every part follows that person's section settings. */
class PersonCards
{
    private const SUBJECTS = 3;

    public function __construct(private readonly ProfileVisibility $visibility, private readonly ClaimBadges $badges) {}

    /**
     * @param  Collection<int, covariant \Illuminate\Database\Eloquent\Model>  $people
     * @param  Organization|null  $at  show their work at this organization
     * @return Collection<int, array{name: string, url: string, photo: string|null, initials: string, headline: string|null, role: string|null, work: string|null, work_url: string|null, position: string|null, location: string, subjects: array<string, string>, open_to: array<int, string>, confirmed: string|null}>
     */
    public function for(Collection $people, string $audience, ?Organization $at = null): Collection
    {
        $profiles = $people->filter(fn ($p) => $p instanceof IndividualProfile)->values();
        $profiles->each(fn (IndividualProfile $p) => $p->loadMissing('photo'));
        $ids = $profiles->pluck('user_id')->all();
        $viewer = Audience::viewer($audience);

        $work = OrganizationAffiliation::query()->with('organization')->whereIn('user_id', $ids)->where('is_current', true)
            ->when($at !== null, fn ($q) => $q->where('organization_id', $at?->id))
            ->orderBy('sort_order')->orderByDesc('id')->get()->unique('user_id')->keyBy('user_id');
        // Only what was confirmed about the workplace on the card. A badge for another one would mislead.
        $badges = $this->badges->forItems('affiliations', $work->pluck('id')->values()->all());
        $subjects = DB::table('profile_subjects')->join('subject_areas', 'subject_areas.id', '=', 'profile_subjects.subject_area_id')
            ->whereIn('user_id', $ids)->orderBy('profile_subjects.sort_order')->get(['user_id', 'name', 'slug'])->groupBy('user_id');

        return $profiles->map(function (IndividualProfile $p) use ($viewer, $audience, $work, $badges, $subjects): array {
            $can = fn (string $section) => $this->visibility->canViewSection($viewer, $p, $section);
            $affiliation = $can('affiliations') ? $work->get($p->user_id) : null;
            $organization = $this->workplace($affiliation);

            return [
                'name' => $p->titledName(),
                'url' => $p->publicUrl(),
                'photo' => $p->photo?->url(),
                'initials' => mb_strtoupper(mb_substr($p->given_name, 0, 1).mb_substr((string) $p->family_name, 0, 1)),
                'headline' => $p->headline,
                'role' => $can('roles') ? $p->user->primaryRole()?->name : null,
                'work' => $organization->official_name ?? $affiliation?->organization_name_text,
                'work_url' => $organization !== null ? route('organizations.show', $organization->slug) : null,
                'position' => $affiliation?->position_title,
                'location' => implode(', ', array_filter([$p->city, $p->countryName()])),
                'subjects' => $can('subjects') ? $subjects->get($p->user_id, collect())->take(self::SUBJECTS)->mapWithKeys(fn (object $s) => [(string) $s->slug => (string) $s->name])->all() : [],
                'open_to' => $this->openTo($p, $audience),
                'confirmed' => $affiliation !== null ? (implode(' · ', $badges[$affiliation->id] ?? []) ?: null) : null,
            ];
        });
    }

    /** @return array<int, string> what the member is open to; only signed-in members may see it */
    private function openTo(IndividualProfile $profile, string $audience): array
    {
        if ($audience !== Audience::MEMBERS) {
            return [];
        }

        return array_values(array_filter(ExpertChoices::LABELS, fn (string $key) => $profile->user->preferences->getAttribute($key) === true, ARRAY_FILTER_USE_KEY));
    }

    /** The page of the workplace, when it has one that everybody may open. */
    private function workplace(?OrganizationAffiliation $affiliation): ?Organization
    {
        $organization = $affiliation?->organization;

        return $organization instanceof Organization && $organization->isPublic() ? $organization : null;
    }
}
