<?php

namespace Modules\Admin\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Identity\Models\User;
use Modules\Profiles\Models\IndividualProfile;
use Symfony\Component\Intl\Countries;

/** The order of the staff list of members: column headings that sort, and the countries to filter by. */
class MemberSorting
{
    /** Column => direction of the first click. Dates and scores start with the highest. */
    public const COLUMNS = ['name' => 'asc', 'email' => 'asc', 'country' => 'asc', 'account' => 'asc', 'profile' => 'desc', 'last_login' => 'desc', 'joined' => 'desc'];

    /** @return array{by: string, dir: 'asc'|'desc'} */
    public function chosen(mixed $by, mixed $dir, bool $canSeeEmail): array
    {
        // Sorting by an address that is not shown would still tell something about it.
        $by = is_string($by) && isset(self::COLUMNS[$by]) && ($by !== 'email' || $canSeeEmail) ? $by : 'joined';

        return ['by' => $by, 'dir' => in_array($dir, ['asc', 'desc'], true) ? $dir : self::COLUMNS[$by]];
    }

    /**
     * Expects the join with individual_profiles. Members without a value come last in both directions.
     *
     * @param  Builder<User>  $query
     * @param  array{by: string, dir: 'asc'|'desc'}  $sort
     */
    public function apply(Builder $query, array $sort): void
    {
        ['by' => $by, 'dir' => $dir] = $sort;

        match ($by) {
            'name' => $query->orderByRaw("lower(coalesce(individual_profiles.display_name, users.name)) {$dir}"),
            'email' => $query->orderBy('users.email', $dir),
            'country' => $this->byCountryName($query, $dir),
            'account' => $query->orderBy('users.status', $dir),
            'profile' => $query->orderByRaw('individual_profiles.completeness_score is null')->orderBy('individual_profiles.completeness_score', $dir),
            'last_login' => $query->orderByRaw('users.last_login_at is null')->orderBy('users.last_login_at', $dir),
            default => null,
        };
        $query->orderBy('users.id', $by === 'joined' ? $dir : 'desc');
    }

    /** @return array<string, string> code => name, for countries that members come from */
    public function countries(): array
    {
        $names = IndividualProfile::query()->whereNotNull('country_code')->distinct()->pluck('country_code')
            ->filter(fn (string $code) => Countries::exists($code))
            ->mapWithKeys(fn (string $code) => [$code => Countries::getName($code)])->all();
        asort($names);

        return $names;
    }

    /** @param  Builder<User>  $query */
    private function byCountryName(Builder $query, string $dir): void
    {
        $query->orderByRaw('individual_profiles.country_code is null');
        $codes = array_keys($this->countries());
        if ($codes !== []) {
            $cases = implode(' ', array_map(fn (int $i) => "when ? then {$i}", array_keys($codes)));
            $query->orderByRaw("case individual_profiles.country_code {$cases} else ".count($codes)." end {$dir}", $codes);
        }
    }
}
