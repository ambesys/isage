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

/** What a directory shows of each person. Every part follows that person's section settings. */
class PersonCards
{
    private const SUBJECTS = 3;

    public function __construct(private readonly ProfileVisibility $visibility, private readonly ClaimBadges $badges) {}

    /**
     * @param  Collection<int, covariant \Illuminate\Database\Eloquent\Model>  $people
     * @return Collection<int, array{name: string, url: string, photo: string|null, initials: string, headline: string|null, role: string|null, work: string|null, location: string, subjects: array<int, string>, confirmed: string|null}>
     */
    public function for(Collection $people, string $audience): Collection
    {
        $profiles = $people->filter(fn ($p) => $p instanceof IndividualProfile)->values();
        $profiles->each(fn (IndividualProfile $p) => $p->loadMissing('photo'));
        $ids = $profiles->pluck('user_id')->all();
        $viewer = Audience::viewer($audience);

        $work = OrganizationAffiliation::query()->with('organization')->whereIn('user_id', $ids)->where('is_current', true)
            ->orderBy('sort_order')->orderByDesc('id')->get()->groupBy('user_id');
        $subjects = DB::table('profile_subjects')->join('subject_areas', 'subject_areas.id', '=', 'profile_subjects.subject_area_id')
            ->whereIn('user_id', $ids)->orderBy('profile_subjects.sort_order')->get(['user_id', 'name'])->groupBy('user_id');

        return $profiles->map(function (IndividualProfile $p) use ($viewer, $work, $subjects): array {
            $can = fn (string $section) => $this->visibility->canViewSection($viewer, $p, $section);
            $confirmed = $this->badges->summary($p->user_id);

            return [
                'name' => $p->display_name,
                'url' => $p->publicUrl(),
                'photo' => $p->photo?->url(),
                'initials' => mb_strtoupper(mb_substr($p->given_name, 0, 1).mb_substr((string) $p->family_name, 0, 1)),
                'headline' => $p->headline,
                'role' => $can('roles') ? $p->user->primaryRole()?->name : null,
                'work' => $can('affiliations') ? $this->workplace($work->get($p->user_id)?->first()) : null,
                'location' => implode(', ', array_filter([$p->city, $p->countryName()])),
                'subjects' => $can('subjects') ? $subjects->get($p->user_id, collect())->take(self::SUBJECTS)->map(fn (object $s) => (string) $s->name)->values()->all() : [],
                'confirmed' => $confirmed !== 'Registered member' ? $confirmed : null,
            ];
        });
    }

    private function workplace(?OrganizationAffiliation $affiliation): ?string
    {
        if ($affiliation === null) {
            return null;
        }
        $organization = $affiliation->organization;

        return ($organization instanceof Organization && $organization->isPublic() ? $organization->official_name : null) ?? $affiliation->getAttribute('organization_name_text');
    }
}
