<?php

namespace Modules\Search\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Integrations\Journals\JournalList;
use Modules\Integrations\Journals\JournalListSync;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Models\RorRecord;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Organizations\Ror\RorFields;
use Symfony\Component\Intl\Countries;

/**
 * What the public registries know and this site does not have yet: institutions
 * from ROR, journals from Crossref. Shown as the answer to a search, or as a list from
 * A to Z while a directory here is still short. No
 * page exists for them until a member picks or claims one.
 */
class RegistryListings
{
    public const LIMIT = 24;

    /** directory => registry */
    private const SOURCES = ['organizations' => 'ror', 'journals' => 'crossref'];

    public function __construct(private readonly RorDirectory $ror, private readonly JournalList $journals) {}

    /** How many entries the registry behind this directory has. 0 = there is none, or it is not imported. */
    public function size(string $directory): int
    {
        return match (self::SOURCES[$directory] ?? null) {
            'ror' => Cache::remember('registry.size.ror', now()->addMinutes(10), fn () => RorRecord::query()->where('status', 'active')->count()),
            'crossref' => Cache::remember('registry.size.crossref', now()->addMinutes(10), fn () => DB::table(JournalListSync::LIVE)->count()),
            default => 0,
        };
    }

    /** @return list<string> codes of the countries in which the directory can show entries of ROR */
    public function countries(): array
    {
        return Cache::remember('registry.countries.ror', now()->addHours(6), fn () => $this->ror->educationalCountries());
    }

    /**
     * @param  array<string, string>  $chosen  the filters of the directory
     * @return array<int, array{name: string, details: string, number: string, link: string|null, action: string, kind: string|null, short: string|null, website: string|null}>
     */
    public function find(string $directory, array $chosen): array
    {
        $text = $chosen['q'] ?? '';
        // The registries know neither our types nor what we have verified.
        if ($text === '' || isset($chosen['type']) || isset($chosen['status'])) {
            return [];
        }

        return match (self::SOURCES[$directory] ?? null) {
            'ror' => $this->institutions($text, $chosen['country'] ?? null),
            'crossref' => isset($chosen['country']) ? [] : $this->journals($text), // Crossref does not say the country
            default => [],
        };
    }

    /**
     * One page of the list from A to Z: educational institutions of a country, or journals by first letter.
     *
     * @return LengthAwarePaginator<int, array{name: string, details: string, number: string, link: string|null, action: string, kind: string|null, short: string|null, website: string|null}>|null
     */
    public function browse(string $directory, ?string $country, string $letter, int $page): ?LengthAwarePaginator
    {
        $source = self::SOURCES[$directory] ?? null;
        if ($source === null || $this->size($directory) === 0 || ($source === 'ror' && $country === null)) {
            return null;
        }

        // The lists change once a month, and counting a large country takes a while.
        $key = $source === 'ror' ? "ror.{$country}" : "crossref.{$letter}";
        [$items, $total] = Cache::remember("registry.browse.{$key}.{$page}", now()->addHours(6), function () use ($source, $country, $letter, $page): array {
            if ($source === 'ror') {
                $found = $this->ror->educational((string) $country, $page, self::LIMIT);

                return [$found['records']->map(fn (RorRecord $r) => $r->only(['ror_id', 'name', 'names_search', 'types', 'links', 'city', 'country_code']))->all(), $found['total']];
            }
            $found = $this->journals->startingWith($letter, $page, self::LIMIT);

            return [$found['journals'], $found['total']];
        });
        if ($total === 0) {
            return null;
        }
        $entries = $source === 'ror' ? $this->institutionEntries(collect($items)) : $this->journalEntries(collect($items));

        return new LengthAwarePaginator($entries, $total, self::LIMIT, $page, ['pageName' => 'list']);
    }

    /** @return array<int, array{name: string, details: string, number: string, link: string|null, action: string, kind: string|null, short: string|null, website: string|null}> */
    private function institutions(string $text, ?string $country): array
    {
        $id = IdentifierTypes::organization()->normalise('ror', $text);
        $records = $id !== null
            ? collect([$this->ror->find($id)])->filter(fn (?RorRecord $r) => $r !== null && $r->status === 'active' && ($country === null || $r->country_code === $country))
            : $this->ror->search($text, self::LIMIT, $country);

        return $this->institutionEntries($records->map(fn (RorRecord $r) => $r->only(['ror_id', 'name', 'names_search', 'types', 'links', 'city', 'country_code'])));
    }

    /**
     * @param  Collection<int, covariant array<string, mixed>>  $records
     * @return array<int, array{name: string, details: string, number: string, link: string|null, action: string, kind: string|null, short: string|null, website: string|null}>
     */
    private function institutionEntries(Collection $records): array
    {
        // Without a country no page can be made, so there is nothing to claim.
        $records = $records->filter(fn (array $r) => $r['country_code'] !== null);
        $here = $this->held($records->map(fn (array $r) => LinkedIdentifier::exclusiveKey('ror', $r['ror_id']))->all());

        return $records->reject(fn (array $r) => isset($here[LinkedIdentifier::exclusiveKey('ror', $r['ror_id'])]))
            ->map(fn (array $r) => [
                'name' => $r['name'],
                'details' => implode(', ', array_filter([$r['city'], Countries::exists($r['country_code']) ? Countries::getName($r['country_code']) : $r['country_code']])),
                'number' => $r['ror_id'],
                'link' => $r['ror_id'],
                'action' => route('app.profile.edit', ['section' => 'affiliations', 'add' => 'affiliations', 'ror' => basename($r['ror_id'])]),
                'kind' => $this->kind($r['types']),
                'short' => $this->acronym($r['name'], $r['names_search']),
                'website' => RorFields::website($r['links']),
            ])->values()->all();
    }

    /** @return array<int, array{name: string, details: string, number: string, link: string|null, action: string, kind: string|null, short: string|null, website: string|null}> */
    private function journals(string $text): array
    {
        $types = IdentifierTypes::organization();
        $issn = $types->normalise('issn_print', $text);

        return $this->journalEntries(collect($issn !== null ? array_filter([$this->journals->find($issn)]) : $this->journals->search($text, self::LIMIT)));
    }

    /**
     * @param  Collection<int, covariant array<string, mixed>>  $found
     * @return array<int, array{name: string, details: string, number: string, link: string|null, action: string, kind: string|null, short: string|null, website: string|null}>
     */
    private function journalEntries(Collection $found): array
    {
        $types = IdentifierTypes::organization();
        $issns = fn (array $j): array => array_values(array_filter([$j['issn_print'], $j['issn_online']]));
        $keys = fn (array $j): array => array_filter(array_map(fn (string $n) => $types->exclusiveKey('issn_print', $n), $issns($j)));
        $here = $this->held($found->flatMap($keys)->all());

        return $found->reject(fn (array $j) => array_intersect_key(array_flip($keys($j)), $here) !== [])
            ->map(fn (array $j) => [
                'name' => $j['name'],
                'details' => (string) $j['publisher'],
                'number' => 'ISSN '.implode(', ', $issns($j)),
                'link' => null,
                'action' => route('app.organizations.create', ['issn' => $issns($j)[0] ?? null]),
                'kind' => null,
                'short' => null,
                'website' => null,
            ])->values()->all();
    }

    /**
     * Numbers that an organization here already has, also when its page is not public.
     *
     * @param  array<int, string>  $keys
     * @return array<string, int>
     */
    private function held(array $keys): array
    {
        return LinkedIdentifier::query()->whereIn('exclusive_key', $keys)->pluck('exclusive_key')->flip()->all();
    }

    /** @param array<int, string> $types ROR's own types. "funder" and "other" say little to a visitor. */
    private function kind(array $types): ?string
    {
        $names = ['education' => 'Education', 'healthcare' => 'Healthcare', 'facility' => 'Research facility', 'government' => 'Government', 'company' => 'Company', 'archive' => 'Archive', 'nonprofit' => 'Nonprofit'];

        return array_values(array_intersect_key($names, array_flip($types)))[0] ?? null;
    }

    /** The shortest name in capitals, such as "MIT". ROR does not say here which of its names is the acronym. */
    private function acronym(string $name, string $names): ?string
    {
        $short = array_filter(explode(' | ', $names), fn (string $n) => $n !== $name && preg_match('/^\p{Lu}[\p{Lu}&.\-]{1,9}$/u', $n));
        usort($short, fn (string $a, string $b) => [mb_strlen($a), $a] <=> [mb_strlen($b), $b]);

        return $short[0] ?? null;
    }
}
