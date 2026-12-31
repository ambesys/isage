<?php

namespace Modules\Search\Services;

use Illuminate\Support\Collection;
use Modules\Identity\Models\User;
use Modules\Profiles\Contracts\BlockChecker;
use Modules\Profiles\Contracts\RelatedProfiles;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Services\ProfileSubjects;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Publications\Models\PublicationClaim;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;
use Modules\Search\Support\SearchQuery;

/**
 * Confirmed co-authors first, then members with the same subject, then members
 * at the same organization, then members with the same role. Each reason uses only what the viewer can see on
 * both profiles. Counts of publications or citations play no part.
 */
class RelatedMembers implements RelatedProfiles
{
    private const SHOWN = 4;

    /** Taken from each search, so that a large group does not always show the same people. */
    private const POOL = 40;

    public function __construct(
        private readonly Search $search,
        private readonly SearchVisibility $visibility,
        private readonly ProfileVisibility $profiles,
        private readonly PersonCards $cards,
        private readonly BlockChecker $blocks,
    ) {}

    public function for(IndividualProfile $profile, ?User $viewer): array
    {
        $audience = Audience::of($viewer);
        $can = fn (IndividualProfile $p, string $section) => $this->profiles->canViewSection(Audience::viewer($audience), $p, $section);
        // Nor does a profile show someone its owner blocked, or the reverse. Visitors do not see themselves either.
        $hidden = [...$this->blocks->hiddenFrom($profile->user_id), ...($viewer ? [$viewer->id, ...$this->blocks->hiddenFrom($viewer->id)] : [])];
        /** @var Collection<int, IndividualProfile> $people by user ID */
        $people = new Collection;
        $reasons = [];
        $add = function (iterable $found, string $reason) use ($profile, $audience, $hidden, &$people, &$reasons): void {
            $new = (new Collection($found))->filter(fn ($p) => $p instanceof IndividualProfile
                && $p->user_id !== $profile->user_id && ! in_array($p->user_id, $hidden, true) && ! $people->has($p->user_id) && ! $p->user->is_demo === ! $profile->user->is_demo
                // Search engines read what visitors see, so visitors see only members who allow search engines.
                && ($audience === Audience::MEMBERS || $p->user->preferences->indexing_opt_in))
                ->sortBy(fn (IndividualProfile $p) => crc32($profile->id.'|'.$p->id));
            foreach ($new->take(self::SHOWN - $people->count()) as $person) {
                $people->put($person->user_id, $person);
                $reasons[$person->user_id] = $reason;
            }
        };

        if ($can($profile, 'publications')) {
            $add($this->coAuthors($profile->user_id, $audience)->filter(fn (IndividualProfile $p) => $can($p, 'publications')), 'Co-author');
        }
        foreach ($can($profile, 'subjects') ? ProfileSubjects::for($profile->user_id) : [] as $subject) {
            if ($people->count() < self::SHOWN) {
                $add($this->having('subject', $subject->slug, $viewer), 'Also works on '.$subject->name);
            }
        }
        if ($people->count() < self::SHOWN && $can($profile, 'affiliations')) {
            $work = OrganizationAffiliation::query()->with('organization')->where('user_id', $profile->user_id)->where('is_current', true)->orderBy('sort_order')->limit(5)->get();
            foreach ($work->map(fn (OrganizationAffiliation $a) => $a->organization)->filter()->unique('id') as $organization) {
                if ($organization->isPublic() && $people->count() < self::SHOWN) {
                    $add($this->having('organization', (string) $organization->id, $viewer), 'Also at '.$organization->official_name);
                }
            }
        }

        $role = $can($profile, 'roles') ? $profile->user->primaryRole() : null;
        if ($people->count() < self::SHOWN && $role !== null) {
            $add((new Collection($this->having('role', $role->code, $viewer)))->filter(fn ($p) => $p instanceof IndividualProfile && $can($p, 'roles')), $role->name);
        }

        $ids = $people->keys()->all();

        return $this->cards->for($people->values(), $audience)->values()->map(fn (array $card, int $i) => [
            'name' => $card['name'], 'url' => $card['url'], 'photo' => $card['photo'], 'initials' => $card['initials'],
            'headline' => $card['headline'], 'reason' => $reasons[$ids[$i]],
        ])->all();
    }

    /** @return Collection<int, IndividualProfile> both are confirmed as authors of the same publication */
    private function coAuthors(int $userId, string $audience): Collection
    {
        $confirmed = fn () => PublicationClaim::query()->where('status', 'confirmed');
        $ids = $confirmed()->whereIn('publication_id', $confirmed()->where('user_id', $userId)->select('publication_id'))
            ->where('user_id', '!=', $userId)->distinct()->limit(200)->pluck('user_id')->all();

        return $this->visibility->visible(EntityType::PERSON, $ids, $audience)->filter(fn ($p) => $p instanceof IndividualProfile);
    }

    /** @return iterable<int, mixed> */
    private function having(string $facet, string $value, ?User $viewer): iterable
    {
        return $this->search->find(new SearchQuery(EntityType::PERSON, facets: [$facet => $value], perPage: self::POOL), $viewer)->getCollection();
    }
}
