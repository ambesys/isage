<?php

namespace Modules\Search\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Integrations\Models\SubjectArea;
use Modules\Platform\Http\Support\DirectoryInput;
use Modules\Publications\Models\Publication;
use Modules\Search\Services\DirectoryFilters;
use Modules\Search\Services\PublicationCards;
use Modules\Search\Services\Search;
use Modules\Search\Services\Topics;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;
use Modules\Search\Support\SearchQuery;

/** /publications: works that members list on their profiles. */
class PublicationDirectoryController
{
    private const PER_PAGE = 20;

    public function __invoke(Request $request, Search $search, PublicationCards $cards, DirectoryFilters $filters, Topics $topics): View
    {
        $audience = Audience::of($request->user());
        $chosen = DirectoryInput::chosen($request, ['q', 'type', 'subject', 'year', 'with', 'sort']);
        $type = $chosen['type'] ?? null;
        $subject = $chosen['subject'] ?? null;
        $year = $chosen['year'] ?? null;

        // With a text, the best match comes first unless the visitor asks for the newest.
        $newest = ! isset($chosen['q']) || ($chosen['sort'] ?? null) === 'newest';
        $publications = $search->find(new SearchQuery(
            type: EntityType::PUBLICATION,
            text: $chosen['q'] ?? '',
            kinds: $type === null ? [] : [$type],
            year: $year === null ? null : (preg_match('/^\d{4}$/', $year) ? (int) $year : 0), // a wrong value finds nothing
            facets: ($subject !== null ? ['subject' => $subject] : []) + (isset($chosen['with']) ? ['has' => $chosen['with']] : []),
            page: DirectoryInput::page($request),
            perPage: self::PER_PAGE,
            newestFirst: $newest,
        ), $request->user());
        $address = route('directory.publications');
        $publications->withPath($address)->appends($chosen);

        $base = new SearchQuery(EntityType::PUBLICATION);
        $options = [
            'type' => ['label' => 'Type', 'any' => 'All types', 'values' => $filters->types('publications', $base, $audience, Publication::TYPES)],
            'subject' => ['label' => 'Subject', 'any' => 'All subjects', 'values' => $filters->subjects('publications', $base, $audience, $subject)],
            'year' => ['label' => 'Year', 'any' => 'All years', 'values' => $filters->years('publications', $base, $audience)],
            'with' => ['label' => 'Only with', 'any' => 'No condition', 'values' => ['open_licence' => 'An open licence', 'doi' => 'A DOI']],
            'sort' => ['label' => 'Order', 'any' => isset($chosen['q']) ? 'Best match' : 'Newest first', 'values' => isset($chosen['q']) ? ['newest' => 'Newest first'] : []],
        ];

        return view('search::publications', [
            'title' => 'Publications',
            'intro' => 'Articles, books, datasets and other works that our members list on their profiles.',
            'pageTitle' => DirectoryInput::title('Publications', [
                $type !== null ? (Publication::TYPES[$type] ?? null) : null,
                $subject !== null ? SubjectArea::query()->where('slug', $subject)->value('name') : null,
                $year,
            ], $publications->currentPage()),
            'address' => $address,
            'results' => $publications,
            'cards' => $cards->for($publications->getCollection(), $request->user()),
            'chosen' => $chosen,
            'filtered' => array_diff_key($chosen, ['sort' => 1]) !== [],
            'options' => array_filter($options, fn (array $o, string $key) => $key !== 'sort' || $o['values'] !== [], ARRAY_FILTER_USE_BOTH),
            'hasTopics' => $topics->any(),
        ]);
    }
}
