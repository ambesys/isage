<?php

namespace Modules\Search\Services;

use Illuminate\Support\Facades\Cache;
use Modules\Integrations\Models\SubjectArea;
use Modules\Organizations\Models\Organization;
use Modules\Search\Contracts\SearchEngine;
use Modules\Search\Support\Regions;
use Modules\Search\Support\SearchQuery;
use Symfony\Component\Intl\Countries;

/**
 * The choices in a directory's filters: only values that this audience can
 * find something with. Small numbers are left out (search.min_filter_count).
 */
class DirectoryFilters
{
    private const MINUTES = 10;

    private const LONGEST = 100;

    public function __construct(private readonly SearchEngine $engine) {}

    /** @return array<string, string> code => label */
    public function countries(string $directory, SearchQuery $base, string $audience): array
    {
        $counts = $this->counts($directory, $base, $audience, 'country', 300);

        return $this->labelled($counts, collect($counts)->map(fn (int $n, string $code) => Countries::exists($code) ? Countries::getName($code) : $code)->all());
    }

    /**
     * @param  array<string, string>  $names  of the organization types in this directory
     * @return array<string, string> code => label
     */
    public function types(string $directory, SearchQuery $base, string $audience, array $names): array
    {
        return $this->labelled($this->counts($directory, $base, $audience, 'kind', self::LONGEST), $names);
    }

    /** @return array<string, string> slug => label; broad fields, plus the chosen subject when it is a narrow one */
    public function subjects(string $directory, SearchQuery $base, string $audience, ?string $chosen): array
    {
        $fields = SubjectArea::query()->where('level', SubjectArea::FIELD)->pluck('name', 'slug')->all();
        $counts = $this->counts($directory, $base, $audience, 'subject', self::LONGEST, array_keys($fields));
        $options = $this->labelled($counts, $fields);
        if ($chosen !== null && ! isset($options[$chosen]) && ($name = SubjectArea::query()->where('slug', $chosen)->value('name')) !== null) {
            $options[$chosen] = $name;
        }

        return $options;
    }

    /** @return array<string, string> code => label */
    public function regions(string $directory, SearchQuery $base, string $audience): array
    {
        return $this->labelled($this->counts($directory, $base, $audience, 'region', self::LONGEST), Regions::names());
    }

    /** @return array<int|string, string> newest first */
    public function years(string $directory, SearchQuery $base, string $audience): array
    {
        $counts = $this->counts($directory, $base, $audience, 'year', 300);
        $options = $this->labelled($counts, collect($counts)->map(fn (int $n, int|string $year) => (string) $year)->all());
        krsort($options);

        return $options;
    }

    /** @return array<string, string> slug => label; the largest ones, plus the chosen one */
    public function organizations(string $directory, SearchQuery $base, string $audience, ?Organization $chosen): array
    {
        $counts = $this->counts($directory, $base, $audience, 'organization', self::LONGEST);
        $names = $sizes = [];
        foreach (Organization::query()->public()->whereKey(array_keys($counts))->get(['id', 'slug', 'official_name']) as $o) {
            $names[$o->slug] = $o->official_name;
            $sizes[$o->slug] = $counts[$o->id] ?? 0;
        }

        return $this->labelled($sizes, $names) + ($chosen !== null ? [$chosen->slug => $chosen->official_name] : []);
    }

    /**
     * @param  array<int, string>|null  $only
     * @return array<int|string, int>
     */
    private function counts(string $directory, SearchQuery $base, string $audience, string $filter, int $limit, ?array $only = null): array
    {
        return Cache::remember("directory.{$directory}.{$audience}.{$filter}", now()->addMinutes(self::MINUTES), fn () => $this->engine->counts($base, $audience, $filter, $limit, $only));
    }

    /**
     * Sorted by name: an order by size would give the small numbers away.
     *
     * @param  array<int|string, int>  $counts
     * @param  array<string, string>  $names
     * @return array<string, string>
     */
    private function labelled(array $counts, array $names): array
    {
        $names = array_intersect_key($names, $counts);
        uasort($names, fn (string $a, string $b) => strcoll(mb_strtolower($a), mb_strtolower($b)));
        $minimum = (int) settings('search.min_filter_count');

        return collect($names)->map(fn (string $name, string $value) => $counts[$value] >= $minimum ? $name.' ('.number_format($counts[$value]).')' : $name)->all();
    }
}
