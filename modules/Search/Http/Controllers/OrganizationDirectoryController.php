<?php

namespace Modules\Search\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Organizations\Models\OrganizationType;
use Modules\Platform\Http\Support\DirectoryInput;
use Modules\Search\Services\DirectoryFilters;
use Modules\Search\Services\OrganizationCards;
use Modules\Search\Services\RegistryListings;
use Modules\Search\Services\Search;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;
use Modules\Search\Support\SearchQuery;
use Symfony\Component\Intl\Countries;

/** Directories of organizations. Each one is a fixed choice of organization types. */
class OrganizationDirectoryController
{
    /** "types" are the only ones listed, "except" are the ones left out. */
    public const DIRECTORIES = [
        'organizations' => ['title' => 'Organizations', 'except' => ['academic_journal', 'journal_publisher', 'publishing_house'], 'intro' => 'Universities, colleges, research organizations, societies and other organizations in academic life.'],
        'universities' => ['title' => 'Universities', 'types' => ['university'], 'intro' => 'Universities that our members work or study at, or that joined themselves.'],
        'colleges' => ['title' => 'Colleges', 'types' => ['college'], 'intro' => 'Colleges that our members work or study at, or that joined themselves.'],
        'research-organizations' => ['title' => 'Research organizations', 'types' => ['research_institute', 'research_center', 'laboratory', 'research_organization', 'think_tank'], 'intro' => 'Research institutes, centers and laboratories.'],
        'journals' => ['title' => 'Journals', 'noun' => 'journal', 'types' => ['academic_journal'], 'intro' => 'Academic journals, listed by name. We do not rank or rate journals.'],
        'publishers' => ['title' => 'Publishers', 'types' => ['journal_publisher', 'publishing_house'], 'intro' => 'Journal publishers and academic publishing houses. We do not rank or rate publishers.'],
    ];

    private const PER_PAGE = 24;

    /** @return array<string, string> the organization types that a directory lists: code => name */
    public static function types(string $directory): array
    {
        $about = self::DIRECTORIES[$directory];

        return OrganizationType::query()->orderBy('sort_order')
            ->when(isset($about['types']), fn ($q) => $q->whereIn('code', $about['types'] ?? []))->whereNotIn('code', $about['except'] ?? [])
            ->pluck('name', 'code')->all();
    }

    public function __invoke(Request $request, string $directory, Search $search, OrganizationCards $cards, DirectoryFilters $filters, RegistryListings $registry): View
    {
        $about = self::DIRECTORIES[$directory];
        $audience = Audience::of($request->user());
        $types = self::types($directory);
        $codes = array_map(strval(...), array_keys($types));

        $chosen = DirectoryInput::chosen($request, ['q', 'type', 'country', 'status']);
        $type = $chosen['type'] ?? null;
        $organizations = $search->find(new SearchQuery(
            type: EntityType::ORGANIZATION,
            text: $chosen['q'] ?? '',
            kinds: $type === null ? $codes : (isset($types[$type]) ? [$type] : ['none']), // a wrong value finds nothing
            country: $chosen['country'] ?? null,
            facets: isset($chosen['status']) ? ['status' => $chosen['status']] : [],
            page: DirectoryInput::page($request),
            perPage: self::PER_PAGE,
        ), $request->user());
        $organizations->withPath(route('directory.'.$directory))->appends($chosen);

        $registrySize = $registry->size($directory);
        $listings = $organizations->currentPage() === 1 && $registrySize > 0 ? $registry->find($directory, $chosen) : [];

        // While few organizations have a page here, the directory starts with the registry's own list, or it would look empty.
        $browse = null;
        $letter = $request->query('letter');
        $letter = is_string($letter) && preg_match('/^[A-Za-z]$/', $letter) ? strtoupper($letter) : 'A';
        if (array_diff(array_keys($chosen), ['country']) === [] && $organizations->currentPage() === 1 && ($chosen !== [] || $organizations->total() < self::PER_PAGE)) {
            $visitor = strtoupper((string) $request->header('CF-IPCountry'));
            $country = $chosen['country'] ?? (Countries::exists($visitor) ? $visitor : null);
            $browse = $directory === 'journals' && $chosen !== [] ? null : $registry->browse($directory, $country, $letter, max(1, min(1000, $request->integer('list', 1))));
            $browse?->withPath(route('directory.'.$directory))->appends($directory === 'journals' ? ['letter' => $letter] : ['country' => $country]);
        }

        $base = new SearchQuery(EntityType::ORGANIZATION, kinds: $codes);
        $options = [
            'type' => ['label' => 'Type', 'any' => 'All types', 'values' => count($types) > 1 ? $filters->types($directory, $base, $audience, $types) : []],
            'country' => ['label' => 'Country', 'any' => 'All countries', 'values' => $this->countries($filters->countries($directory, $base, $audience), $directory === 'organizations' && $registrySize > 0 ? $registry->countries() : [])],
            'status' => ['label' => 'Status', 'any' => 'All pages', 'values' => ['verified' => 'Verified organizations']],
        ];

        return view('search::organizations', [
            'title' => $about['title'],
            'intro' => $about['intro'],
            'pageTitle' => DirectoryInput::title($about['title'], [
                $type !== null ? ($types[$type] ?? null) : null,
                isset($chosen['country']) && Countries::exists($chosen['country']) ? Countries::getName($chosen['country']) : null,
            ], $organizations->currentPage()),
            'address' => route('directory.'.$directory),
            'results' => $organizations,
            'cards' => $cards->for($organizations->getCollection()),
            'chosen' => $chosen,
            'listings' => $browse ? $browse->items() : $listings,
            'browse' => $browse,
            'letter' => $letter,
            'browseCountry' => isset($country) && Countries::exists($country) ? Countries::getName($country) : null,
            'noun' => $about['noun'] ?? 'organization',
            'registrySize' => $registrySize,
            'source' => $directory === 'journals' ? 'Crossref' : 'ROR',
            'options' => array_filter($options, fn (array $o) => $o['values'] !== []),
            // Only the plain first page, and only when it shows something (docs/SEO_IMPLEMENTATION_PLAN.md).
            'robots' => $chosen === [] && $browse === null && $organizations->currentPage() === 1 && $organizations->isNotEmpty() ? null : 'noindex,follow',
        ]);
    }

    /**
     * Also the countries that only the registry has entries for.
     *
     * @param  array<string, string>  $here
     * @param  list<string>  $registry
     * @return array<string, string>
     */
    private function countries(array $here, array $registry): array
    {
        $names = $here + array_intersect_key(Countries::getNames(), array_flip($registry));
        uasort($names, fn (string $a, string $b) => strcoll(mb_strtolower($a), mb_strtolower($b)));

        return $names;
    }
}
