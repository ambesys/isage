<?php

namespace Modules\Search\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Search\Contracts\SearchEngine;
use Modules\Search\Models\SearchDocument;
use Modules\Search\Support\SearchQuery;

/** MySQL full-text search. SQLite (local work and quick tests) compares text instead. */
class DatabaseSearchEngine implements SearchEngine
{
    private const MAX_WORDS = 8;

    /** Shorter words, and MySQL's own list of common words, are not in its full-text index. */
    private const SHORTEST = 3;

    private const NOT_INDEXED = ['a', 'about', 'an', 'are', 'as', 'at', 'be', 'by', 'com', 'de', 'en', 'for', 'from', 'how', 'i', 'in', 'is', 'it', 'la', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www'];

    public function put(string $type, int $id, array $documents): void
    {
        DB::transaction(function () use ($type, $id, $documents): void {
            $all = SearchDocument::query()->where('entity_type', $type)->where('entity_id', $id);
            (clone $all)->whereNotIn('audience', array_keys($documents))->delete();

            foreach ($documents as $audience => $document) {
                $row = SearchDocument::query()->updateOrCreate(['entity_type' => $type, 'entity_id' => $id, 'audience' => $audience], [
                    'title' => mb_substr($document['title'], 0, 500),
                    'body' => mb_strcut($document['body'], 0, 60000),
                    'kind' => $document['kind'] ?? null,
                    'country_code' => $document['country_code'] ?? null,
                    'year' => $document['year'] ?? null,
                    'indexed_at' => now(),
                ]);

                $facets = [];
                foreach ($document['facets'] ?? [] as $facet => $values) {
                    foreach (array_unique($values) as $value) {
                        $facets[] = ['search_document_id' => $row->id, 'facet' => $facet, 'value' => $value];
                    }
                }
                DB::table('search_facets')->where('search_document_id', $row->id)->delete();
                DB::table('search_facets')->insertOrIgnore($facets);
            }
        }, attempts: 3);
    }

    public function forgetOlderThan(string $type, Carbon $since): int
    {
        return SearchDocument::query()->where('entity_type', $type)->where('indexed_at', '<', $since)->delete();
    }

    public function counts(SearchQuery $query, string $audience, string $filter, int $limit, ?array $only = null): array
    {
        $found = $this->filtered($query, $audience);
        $column = match ($filter) {
            'country' => 'country_code',
            'kind' => 'kind',
            'year' => 'year',
            default => 'search_facets.value',
        };
        if ($column === 'search_facets.value') {
            $found->join('search_facets', 'search_facets.search_document_id', '=', 'search_documents.id')->where('search_facets.facet', $filter);
        }

        return $found->whereNotNull($column)->when($only !== null, fn (Builder $q) => $q->whereIn($column, $only ?? []))
            ->groupBy($column)->selectRaw("{$column} as filter_value, count(*) as results")->orderByDesc('results')->orderBy('filter_value')->limit($limit)
            ->toBase()->pluck('results', 'filter_value')->map(fn ($n) => (int) $n)->all();
    }

    /** @return Builder<SearchDocument> everything but the text */
    private function filtered(SearchQuery $query, string $audience): Builder
    {
        $found = SearchDocument::query()->where('entity_type', $query->type)->where('audience', $audience)
            ->when($query->kinds !== [], fn (Builder $q) => $q->whereIn('kind', $query->kinds))
            ->when($query->country !== null, fn (Builder $q) => $q->where('country_code', $query->country))
            ->when($query->year !== null, fn (Builder $q) => $q->where('year', $query->year))
            ->when($query->without !== [], fn (Builder $q) => $q->whereNotIn('entity_id', $query->without));

        foreach ($query->facets as $facet => $value) {
            $found->whereExists(fn ($q) => $q->from('search_facets')->whereColumn('search_facets.search_document_id', 'search_documents.id')
                ->where('facet', $facet)->whereIn('value', (array) $value));
        }

        return $found;
    }

    public function search(SearchQuery $query, string $audience): array
    {
        $found = $this->filtered($query, $audience);

        $text = trim(mb_substr($query->text, 0, 200));
        if ($text !== '') {
            $words = $this->words($text);
            if ($words === []) {
                return ['ids' => [], 'total' => 0];
            }
            $this->match($found, $words);
        }

        $total = $found->count();
        if ($query->newestFirst) {
            $found->orderByDesc('year');
        } elseif ($text !== '') {
            $this->rank($found, $text, $words);
        }

        return [
            'ids' => $found->orderBy('title')->orderBy('entity_id')->forPage($query->page, $query->perPage)->pluck('entity_id')->all(),
            'total' => $total,
        ];
    }

    /** @return array<int, string> */
    private function words(string $text): array
    {
        $words = array_values(array_unique(array_filter(preg_split('/[^\p{L}\p{N}\p{M}]+/u', mb_strtolower($text)) ?: [], fn (string $w) => $w !== '')));
        $useful = array_values(array_diff($words, self::NOT_INDEXED));

        return array_slice($useful !== [] ? $useful : $words, 0, self::MAX_WORDS);
    }

    /**
     * Every word must appear, at least as the beginning of a word.
     *
     * @param  Builder<SearchDocument>  $found
     * @param  array<int, string>  $words
     */
    private function match(Builder $found, array $words): void
    {
        $indexed = DB::getDriverName() === 'mysql' ? array_values(array_filter($words, $this->isIndexed(...))) : [];
        if ($indexed !== []) {
            $found->whereRaw('match(title, body) against(? in boolean mode)', [$this->expression($indexed)]);
        }

        foreach (array_diff($words, $indexed) as $word) {
            // Chinese, Japanese and Korean have no spaces, so a word can start anywhere.
            $start = $this->hasNoSpaces($word) ? '%' : '% ';
            $like = $start.$this->escape($word).'%';
            $found->whereRaw("(concat(' ', replace(title, '-', ' ')) like ? escape '!' or concat(' ', replace(body, '-', ' ')) like ? escape '!')", [$like, $like]);
        }
    }

    /**
     * An exact name, then names that begin with the text, then names with
     * every word, then the rest. Never by the number of publications or citations.
     *
     * @param  Builder<SearchDocument>  $found
     * @param  array<int, string>  $words
     */
    private function rank(Builder $found, string $text, array $words): void
    {
        $inTitle = implode(' and ', array_fill(0, count($words), "title like ? escape '!'"));
        $found->orderByRaw("case when lower(title) = ? then 0 when title like ? escape '!' then 1 when {$inTitle} then 2 else 3 end", [
            mb_strtolower($text), $this->escape($text).'%', ...array_map(fn (string $w) => '%'.$this->escape($w).'%', $words),
        ]);

        $indexed = array_values(array_filter($words, $this->isIndexed(...)));
        if (DB::getDriverName() === 'mysql' && $indexed !== []) {
            $found->orderByRaw('match(title, body) against(? in boolean mode) desc', [$this->expression($indexed)]);
        }
    }

    private function isIndexed(string $word): bool
    {
        return mb_strlen($word) >= self::SHORTEST && ! in_array($word, self::NOT_INDEXED, true) && ! $this->hasNoSpaces($word);
    }

    private function hasNoSpaces(string $word): bool
    {
        return preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Thai}]/u', $word) === 1;
    }

    /** @param array<int, string> $words letters and digits only, so they cannot contain an operator */
    private function expression(array $words): string
    {
        return implode(' ', array_map(fn (string $w) => "+{$w}*", $words));
    }

    private function escape(string $text): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text);
    }
}
