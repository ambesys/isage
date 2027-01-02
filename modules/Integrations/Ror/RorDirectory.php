<?php

namespace Modules\Integrations\Ror;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Integrations\Models\RorRecord;

/** Reads the local copy of ROR. It never calls ROR's own API. */
class RorDirectory
{
    /** Words that MySQL leaves out of its full-text index. */
    public const NOT_INDEXED = ['a', 'about', 'an', 'are', 'as', 'at', 'be', 'by', 'com', 'de', 'en', 'for', 'from', 'how', 'i', 'in', 'is', 'it', 'la', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www'];

    public function find(string $rorId): ?RorRecord
    {
        return RorRecord::query()->find($rorId);
    }

    /** The active institution with exactly this main name, unless several share it. */
    public function named(string $name): ?RorRecord
    {
        $found = $this->active(null)->where('name', $name)->limit(2)->get();

        return $found->count() === 1 ? $found->first() : null;
    }

    /** Enough to rank well, few enough to stay fast for words like "university". */
    private const CANDIDATES = 200;

    /**
     * Active institutions by any of their names. An exact name, alias or
     * acronym comes first, then matches in the main name, then the rest. In
     * each group, institutions with the most related ones come first.
     *
     * @return Collection<int, RorRecord>
     */
    public function search(string $text, int $limit = 10, ?string $country = null): Collection
    {
        $text = trim(mb_substr($text, 0, 100));
        if (mb_strlen($text) < 2) {
            return new Collection;
        }

        $words = array_values(array_filter(
            preg_split('/[^\p{L}\p{N}\p{M}]+/u', mb_strtolower($text)) ?: [],
            fn (string $w) => mb_strlen($w) >= 3 && ! in_array($w, self::NOT_INDEXED, true),
        ));

        $found = $this->active($country)->whereRaw("name like ? escape '!'", [$this->escape($text).'%'])->orderByDesc('relation_count')->limit(self::CANDIDATES)->get();
        if ($words !== []) {
            // Whole words as well as beginnings, or "MIT" would drown in "Mitsubishi".
            $found = $found->merge($this->withWords($words, false, $country))->merge($this->withWords($words, true, $country));
        } elseif (preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $text)) {
            $found = $found->merge($this->active($country)->whereRaw("names_search like ? escape '!'", ['%'.$this->escape($text).'%'])->limit(self::CANDIDATES)->get());
        }

        $wanted = mb_strtolower($text);
        $rank = function (RorRecord $r) use ($wanted, $words): int {
            if (in_array($wanted, explode(' | ', mb_strtolower($r->names_search)), true)) {
                return 0;
            }
            $name = mb_strtolower($r->name);

            return collect($words ?: [$wanted])->every(fn (string $w) => str_contains($name, $w)) ? 1 : 2;
        };

        return $found->unique('ror_id')
            ->sortBy([fn (RorRecord $a, RorRecord $b) => [$rank($a), -$a->relation_count, mb_strlen($a->name), $a->name] <=> [$rank($b), -$b->relation_count, mb_strlen($b->name), $b->name]])
            ->take($limit)->values();
    }

    /** @return list<string> codes of the countries that the list below has entries for */
    public function educationalCountries(): array
    {
        return array_values($this->active(null)->where('types', 'like', '%"education"%')->whereNotNull('country_code')->select('country_code')->distinct()->pluck('country_code')->all());
    }

    /**
     * Universities, colleges and schools of one country by name. Companies, hospitals and others are found by searching.
     *
     * @return array{records: Collection<int, RorRecord>, total: int}
     */
    public function educational(string $country, int $page, int $perPage): array
    {
        $query = $this->active($country)->where('types', 'like', '%"education"%');

        return ['total' => (clone $query)->count(), 'records' => $query->orderBy('name')->orderBy('ror_id')->forPage($page, $perPage)->get()];
    }

    /** @return list<string> city names in one country that start with the text */
    public function cities(string $country, string $start, int $limit = 8): array
    {
        if (mb_strlen($start) < 2) {
            return [];
        }

        return array_values(RorRecord::query()->where('status', 'active')->where('country_code', $country)
            ->whereRaw("city like ? escape '!'", [$this->escape($start).'%'])
            ->groupBy('city')->orderByRaw('count(*) desc')->orderBy('city')->limit($limit)->pluck('city')->all());
    }

    /** @return Builder<RorRecord> */
    private function active(?string $country): Builder
    {
        return RorRecord::query()->where('status', 'active')->when($country !== null, fn (Builder $q) => $q->where('country_code', $country))->select(['ror_id', 'status', 'name', 'names_search', 'country_code', 'city', 'types', 'links', 'relation_count']);
    }

    /**
     * @param  array<int, string>  $words
     * @return Collection<int, RorRecord>
     */
    private function withWords(array $words, bool $beginnings, ?string $country): Collection
    {
        $query = $this->active($country);
        if (DB::getDriverName() === 'mysql') {
            $query->whereRaw('match(names_search) against(? in boolean mode)', [implode(' ', array_map(fn ($w) => '+'.$w.($beginnings ? '*' : ''), $words))]);
        } else {
            foreach ($words as $word) {
                $query->whereRaw("names_search like ? escape '!'", ['%'.$this->escape($word).'%']);
            }
        }

        return $query->orderByDesc('relation_count')->limit(self::CANDIDATES)->get();
    }

    private function escape(string $text): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text);
    }

    /** Follows "successor" links from a retired record to an active one. Never guesses. */
    public function successorOf(string $rorId): RorSuccessor
    {
        $seen = [];
        while (! isset($seen[$rorId])) {
            $seen[$rorId] = true;
            $record = $this->find($rorId);
            if ($record === null) {
                return new RorSuccessor;
            }
            if ($record->status === 'active') {
                return count($seen) === 1 ? new RorSuccessor : new RorSuccessor($rorId);
            }

            $next = collect($record->relationships)->where('type', 'successor')->pluck('id')->unique()->values()->all();
            if (count($next) !== 1) {
                return new RorSuccessor(null, $next);
            }
            $rorId = $next[0];
        }

        return new RorSuccessor; // the links go round in a circle
    }
}
