<?php

namespace Modules\Search\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Organizations\Models\Organization;
use Modules\Platform\Http\Support\DirectoryInput;
use Modules\Search\Services\DirectoryFilters;
use Modules\Search\Services\PersonCards;
use Modules\Search\Services\Search;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;
use Modules\Search\Support\ExpertChoices;
use Modules\Search\Support\SearchQuery;

/** /experts: members who said that they want to be found as a reviewer or expert. Only for signed-in members. */
class ExpertFinderController
{
    private const PER_PAGE = 24;

    public function __invoke(Request $request, Search $search, PersonCards $cards, DirectoryFilters $filters): View
    {
        $audience = Audience::of($request->user());
        $chosen = DirectoryInput::chosen($request, ['q', 'for', 'subject', 'institution', 'region']);
        $organization = isset($chosen['institution']) ? Organization::query()->public()->where('slug', $chosen['institution'])->first() : null;
        $for = $chosen['for'] ?? null;
        $subject = $chosen['subject'] ?? null;
        $everyone = ['open_to' => array_keys(ExpertChoices::LABELS)];

        $people = $search->find(new SearchQuery(
            type: EntityType::PERSON,
            text: $chosen['q'] ?? '',
            facets: ['open_to' => $for === null ? $everyone['open_to'] : (isset(ExpertChoices::LABELS[$for]) ? $for : [])]
                + ($subject !== null ? ['subject' => $subject] : [])
                + (isset($chosen['institution']) ? ['organization' => (string) ($organization->id ?? 0)] : [])
                + (isset($chosen['region']) ? ['region' => $chosen['region']] : []),
            page: DirectoryInput::page($request),
            perPage: self::PER_PAGE,
        ), $request->user());
        $address = route('experts');
        $people->withPath($address)->appends($chosen);
        $base = new SearchQuery(EntityType::PERSON, facets: $everyone);

        return view('search::experts', [
            'address' => $address,
            'results' => $people,
            'cards' => $cards->for($people->getCollection(), $audience),
            'chosen' => $chosen,
            'options' => [
                'for' => ['label' => 'Open to', 'any' => 'Either', 'values' => ExpertChoices::LABELS],
                'subject' => ['label' => 'Subject', 'any' => 'All subjects', 'values' => $filters->subjects('experts', $base, $audience, $subject)],
                'institution' => ['label' => 'Organization', 'any' => 'All organizations', 'values' => $filters->organizations('experts', $base, $audience, $organization)],
                'region' => ['label' => 'Region', 'any' => 'All regions', 'values' => $filters->regions('experts', $base, $audience)],
            ],
        ]);
    }
}
