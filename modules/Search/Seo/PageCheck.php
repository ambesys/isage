<?php

namespace Modules\Search\Seo;

use Illuminate\Support\Facades\Storage;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Seo\OrganizationSeo;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Seo\ProfileSeo;
use Modules\Publications\Models\Publication;
use Modules\Publications\Seo\PublicationSeo;
use Modules\Publications\Services\PublicationMembers;

/**
 * Looks at every page that search engines may list: how many there are, why
 * others are left out, and which ones look the same in search results. Names
 * no member whose page is left out.
 */
class PageCheck
{
    private const FILE = 'seo/check.json';

    private const CHUNK = 200;

    private const EXAMPLES = 50;

    public function __construct(
        private readonly ProfileSeo $profiles,
        private readonly OrganizationSeo $organizations,
        private readonly PublicationSeo $publicationSeo,
        private readonly PublicationMembers $publications,
    ) {}

    /** @return array<string, mixed> */
    public function run(): array
    {
        $listed = ['profiles' => 0, 'organizations' => 0, 'publications' => 0];
        $left = ['profiles' => [], 'organizations' => [], 'publications' => []];
        $seen = ['title' => [], 'description' => []];
        $note = function (string $what, string $text, string $url) use (&$seen): void {
            $seen[$what][hash('xxh128', mb_strtolower($text))][] = $url;
        };

        // Members who did not allow search engines are not counted: there is nothing to fix.
        $profiles = IndividualProfile::query()->with(['user.preferences', 'user.academicRoles', 'sectionVisibility'])
            ->whereHas('user', fn ($q) => $q->where('is_demo', false))
            ->whereHas('user.preferences', fn ($q) => $q->where('indexing_opt_in', true))->lazyById(self::CHUNK);
        foreach ($profiles as $profile) {
            $missing = $this->profiles->missing($profile);
            foreach ($missing as $reason) {
                $left['profiles'][$reason] = ($left['profiles'][$reason] ?? 0) + 1;
            }
            if ($missing === []) {
                $listed['profiles']++;
                $page = $this->profiles->describe($profile);
                $note('title', $page['title'], $profile->publicUrl());
                $note('description', $page['description'], $profile->publicUrl());
            }
        }

        $silent = [];
        foreach (Organization::query()->public()->claimed()->where('is_demo', false)->with('type')->lazyById(self::CHUNK) as $organization) {
            if (! $this->organizations->indexable($organization)) {
                $left['organizations']['unverified'] = ($left['organizations']['unverified'] ?? 0) + 1;

                continue;
            }
            $listed['organizations']++;
            $url = route('organizations.show', $organization->slug);
            $page = $this->organizations->describe($organization);
            $note('title', $page['title'], $url);
            if (blank($organization->description)) {
                $silent[] = $url;
            } else {
                $note('description', $page['description'], $url);
            }
        }
        if ($unclaimed = Organization::query()->public()->where('is_demo', false)->whereNotIn('id', Organization::query()->claimed()->select('id'))->count()) {
            $left['organizations']['unclaimed'] = $unclaimed;
        }

        foreach (Publication::query()->whereHas('claims', fn ($q) => $q->where('status', 'confirmed'))->lazyById(self::CHUNK) as $publication) {
            if (! $this->publications->indexable($publication)) {
                $left['publications']['member_choice'] = ($left['publications']['member_choice'] ?? 0) + 1;

                continue;
            }
            $listed['publications']++;
            $note('title', $this->publicationSeo->describe($publication, collect(), 0, collect())['title'], $publication->publicUrl());
        }

        $same = fn (string $what) => array_values(array_filter($seen[$what], fn (array $urls) => count($urls) > 1));
        $result = [
            'checked_at' => now()->toAtomString(),
            'listed' => $listed,
            'left_out' => $left,
            'same_title' => $this->examples($same('title')),
            'same_description' => $this->examples($same('description')),
            'no_description' => $this->examples($silent),
        ];
        Storage::disk('local')->put(self::FILE, json_encode($result, JSON_THROW_ON_ERROR));

        return $result;
    }

    /** @return array<string, mixed>|null the last result */
    public function last(): ?array
    {
        $json = Storage::disk('local')->get(self::FILE);

        return $json === null ? null : json_decode($json, true);
    }

    /**
     * @param  array<int, mixed>  $all
     * @return array{total: int, examples: array<int, mixed>}
     */
    private function examples(array $all): array
    {
        return ['total' => count($all), 'examples' => array_map(fn (mixed $one) => is_array($one) ? array_slice($one, 0, 10) : $one, array_slice($all, 0, self::EXAMPLES))];
    }
}
