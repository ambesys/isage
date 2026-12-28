<?php

namespace Modules\Integrations\Journals;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Integrations\Ror\RorDirectory;

/**
 * Reads the local copy of Crossref's journal list, for suggestions and ISSN
 * checks. Titles are ordered by how well they match, never by publisher.
 */
class JournalList
{
    private const CANDIDATES = 200;

    /** @return array{source: string, name: string, publisher: string|null, website: null, issn_print: string|null, issn_online: string|null}|null null when no title, or more than one, has this ISSN */
    public function find(string $issn): ?array
    {
        $rows = $this->rows()->where('issn_print', $issn)->orWhere('issn_online', $issn)->limit(2)->get();

        return $rows->count() === 1 ? $this->result($rows->first()) : null;
    }

    /** @return array<int, array{source: string, name: string, publisher: string|null, website: null, issn_print: string|null, issn_online: string|null}> */
    public function search(string $text, int $limit = 8): array
    {
        $text = trim(mb_substr($text, 0, 150));
        if (mb_strlen($text) < 3) {
            return [];
        }

        $words = array_values(array_unique(array_filter(
            preg_split('/[^\p{L}\p{N}\p{M}]+/u', mb_strtolower($text)) ?: [],
            fn (string $w) => mb_strlen($w) >= 3 && ! in_array($w, RorDirectory::NOT_INDEXED, true),
        )));

        // Short titles first: "Nature" must not be lost among hundreds of longer titles that start the same.
        $found = $this->rows()->whereRaw("title like ? escape '!'", [$this->escape($text).'%'])->orderByRaw('length(title)')->limit(self::CANDIDATES)->get();
        if ($words !== []) {
            $found = $found->merge($this->withWords($words));
        }

        $wanted = mb_strtolower($text);
        $rank = fn (object $r): int => match (true) {
            mb_strtolower($r->title) === $wanted => 0,
            str_starts_with(mb_strtolower($r->title), $wanted) => 1,
            default => 2,
        };

        return $found->unique('id')->sortBy([fn (object $a, object $b) => [$rank($a), mb_strlen($a->title), $a->title, $a->id] <=> [$rank($b), mb_strlen($b->title), $b->title, $b->id]])
            ->take($limit)->map($this->result(...))->values()->all();
    }

    /**
     * Journals by the first letter of their title.
     *
     * @return array{journals: array<int, array{source: string, name: string, publisher: string|null, website: null, issn_print: string|null, issn_online: string|null}>, total: int}
     */
    public function startingWith(string $letter, int $page, int $perPage): array
    {
        $query = $this->rows()->whereRaw("title like ? escape '!'", [$this->escape($letter).'%']);

        return ['total' => (clone $query)->count(), 'journals' => $query->orderBy('title')->orderBy('id')->forPage($page, $perPage)->get()->map($this->result(...))->values()->all()];
    }

    public function isEmpty(): bool
    {
        return ! $this->rows()->exists();
    }

    /**
     * @param  array<int, string>  $words
     * @return Collection<int, \stdClass>
     */
    private function withWords(array $words): Collection
    {
        $query = $this->rows();
        if (DB::getDriverName() === 'mysql') {
            $query->whereRaw('match(title) against(? in boolean mode)', [implode(' ', array_map(fn ($w) => '+'.$w.'*', $words))]);
        } else {
            foreach ($words as $word) {
                $query->whereRaw("title like ? escape '!'", ['%'.$this->escape($word).'%']);
            }
        }

        return $query->orderByRaw('length(title)')->limit(self::CANDIDATES)->get();
    }

    private function rows(): Builder
    {
        return DB::table(JournalListSync::LIVE);
    }

    /** @return array{source: string, name: string, publisher: string|null, website: null, issn_print: string|null, issn_online: string|null} */
    private function result(\stdClass $row): array
    {
        return ['source' => 'Crossref', 'name' => $row->title, 'publisher' => $row->publisher, 'website' => null, 'issn_print' => $row->issn_print, 'issn_online' => $row->issn_online];
    }

    private function escape(string $text): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text);
    }
}
