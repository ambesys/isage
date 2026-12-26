<?php

namespace Modules\Search\Services;

use Modules\Identity\Models\User;
use Modules\Organizations\Contracts\OrganizationPeople;
use Modules\Organizations\Models\Organization;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;
use Modules\Search\Support\SearchQuery;

class PeopleOfOrganization implements OrganizationPeople
{
    private const SHOWN = 6;

    public function __construct(private readonly Search $search, private readonly PersonCards $cards) {}

    public function preview(Organization $organization, ?User $viewer): ?array
    {
        $people = $this->search->find(new SearchQuery(EntityType::PERSON, facets: ['organization' => (string) $organization->id], perPage: self::SHOWN), $viewer);
        if ($people->isEmpty()) {
            return null;
        }

        return [
            'total' => $people->total(),
            'people' => $this->cards->for($people->getCollection(), Audience::of($viewer), $organization)
                ->map(fn (array $card) => ['name' => $card['name'], 'url' => $card['url'], 'position' => $card['position'], 'confirmed' => $card['confirmed']])->all(),
            'url' => route('organizations.people', $organization->slug),
        ];
    }
}
