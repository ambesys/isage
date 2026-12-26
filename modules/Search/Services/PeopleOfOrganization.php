<?php

namespace Modules\Search\Services;

use Modules\Identity\Models\User;
use Modules\Organizations\Contracts\OrganizationPeople;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;
use Modules\Search\Support\SearchQuery;

class PeopleOfOrganization implements OrganizationPeople
{
    private const SHOWN = 6;

    private const POOL = 60;

    public function __construct(private readonly Search $search, private readonly PersonCards $cards) {}

    public function preview(Organization $organization, ?User $viewer): ?array
    {
        $people = $this->search->find(new SearchQuery(EntityType::PERSON, facets: ['organization' => (string) $organization->id], perPage: self::POOL), $viewer);
        if ($people->isEmpty()) {
            return null;
        }
        $audience = Audience::of($viewer);
        // Search engines read what visitors see, so visitors see only members who allow search engines. The full list is closed to search engines.
        $shown = $people->getCollection()->filter(fn ($p) => $audience === Audience::MEMBERS || ($p instanceof IndividualProfile && $p->user->preferences->indexing_opt_in))->take(self::SHOWN)->values();

        return [
            'total' => $people->total(),
            'people' => $this->cards->for($shown, $audience, $organization)
                ->map(fn (array $card) => ['name' => $card['name'], 'url' => $card['url'], 'position' => $card['position'], 'confirmed' => $card['confirmed']])->all(),
            'url' => route('organizations.people', $organization->slug),
        ];
    }
}
