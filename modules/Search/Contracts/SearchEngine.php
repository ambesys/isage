<?php

namespace Modules\Search\Contracts;

use Illuminate\Support\Carbon;
use Modules\Search\Support\SearchQuery;

/**
 * Where the search copy lives. Today that is MySQL. Another engine only has to
 * implement this; who may see what is decided outside it.
 */
interface SearchEngine
{
    /**
     * Replaces everything stored for one entity. An audience that is missing
     * from $documents finds nothing.
     *
     * @param  array<string, array{title: string, body: string, kind?: string|null, country_code?: string|null, year?: int|null, facets?: array<string, array<int, string>>}>  $documents  by audience
     */
    public function put(string $type, int $id, array $documents): void;

    /** Removes what was not written since then. Returns the number of removed documents. */
    public function forgetOlderThan(string $type, Carbon $since): int;

    /** @return array{ids: array<int, int>, total: int} best match first */
    public function search(SearchQuery $query, string $audience): array;

    /**
     * How many results each value of a filter has, largest first.
     *
     * @param  string  $filter  "country", "kind", "year" or the name of a facet
     * @param  array<int, string>|null  $only  count just these values
     * @return array<int|string, int>
     */
    public function counts(SearchQuery $query, string $audience, string $filter, int $limit, ?array $only = null): array;
}
