<?php

namespace Modules\Search\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Integrations\Models\SubjectArea;
use Modules\Platform\Http\Support\DirectoryInput;
use Modules\Search\Services\OrganizationCards;
use Modules\Search\Services\PersonCards;
use Modules\Search\Services\PublicationCards;
use Modules\Search\Services\Search;
use Modules\Search\Services\Topics;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;
use Modules\Search\Support\SearchQuery;
use Modules\Shared\Support\PublicId;

/** /search: one text, looked for in everything the directories list. */
class SearchController
{
    /** "few" is how many the page with all kinds shows of each. */
    private const KINDS = [
        'people' => ['type' => EntityType::PERSON, 'label' => 'People', 'few' => 6, 'many' => 24],
        'organizations' => ['type' => EntityType::ORGANIZATION, 'label' => 'Organizations', 'few' => 6, 'many' => 24],
        'publications' => ['type' => EntityType::PUBLICATION, 'label' => 'Publications', 'few' => 4, 'many' => 20],
    ];

    public function __invoke(Request $request, Search $search, PersonCards $people, OrganizationCards $organizations, PublicationCards $publications, Topics $topics): View
    {
        $chosen = DirectoryInput::chosen($request, ['q', 'type']);
        $text = $chosen['q'] ?? '';
        $only = isset(self::KINDS[$chosen['type'] ?? '']) ? $chosen['type'] : null;
        $viewer = $request->user();
        $audience = Audience::of($viewer);

        $groups = [];
        foreach ($text === '' ? [] : self::KINDS as $kind => $about) {
            $results = $search->find(new SearchQuery(
                type: $about['type'],
                text: $text,
                page: $only === $kind ? DirectoryInput::page($request) : 1,
                perPage: $about[$only === $kind ? 'many' : 'few'],
            ), $viewer);
            $address = route('search', ['q' => $text, 'type' => $kind]);
            $groups[$kind] = [
                'label' => $about['label'],
                'url' => $address,
                'results' => $results->withPath(route('search'))->appends(['q' => $text, 'type' => $kind]),
                'cards' => $only !== null && $only !== $kind ? collect() : match ($kind) {
                    'people' => $people->for($results->getCollection(), $audience),
                    'organizations' => $organizations->for($results->getCollection()),
                    default => $publications->for($results->getCollection()),
                },
            ];
        }

        return view('search::search', [
            'text' => $text,
            'only' => $only,
            'fields' => $text === '' && page_exists('/topics') ? $topics->all()->where('level', SubjectArea::FIELD)->values() : collect(),
            'groups' => $groups,
            'total' => array_sum(array_map(fn (array $g) => $g['results']->total(), $groups)),
            // Never looked up here: /verify limits how many IDs a visitor can try.
            'id' => PublicId::kindOf($normalised = PublicId::normalise($text)) !== null ? $normalised : null,
            'isMember' => $audience === Audience::MEMBERS,
        ]);
    }
}
