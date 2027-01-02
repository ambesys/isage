<?php

namespace Modules\Search\Sitemaps;

use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\PartnerOffer;
use Modules\Organizations\Seo\OrganizationSeo;
use Modules\Platform\Http\Controllers\PageController;
use Modules\Platform\Models\Post;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Seo\ProfileSeo;
use Modules\Publications\Models\Publication;
use Modules\Publications\Services\PublicationMembers;
use Modules\Search\Http\Controllers\OrganizationDirectoryController;

/** What each sitemap lists. The pages' own indexing rules decide, so a sitemap never names a page that is "noindex". */
class SitemapSources
{
    private const CHUNK = 200;

    public function __construct(
        private readonly ProfileSeo $profiles,
        private readonly OrganizationSeo $organizations,
        private readonly PublicationMembers $publications,
    ) {}

    /** @return array<string, \Closure(): iterable<int, array{0: string, 1: string|null}>> type => addresses, each with its last change if that is known */
    public function all(): array
    {
        return [
            'pages' => $this->pages(...),
            'profiles' => $this->profiles(...),
            'organizations' => fn () => $this->organizations('organizations'),
            'journals' => fn () => $this->organizations('journals'),
            'publishers' => fn () => $this->organizations('publishers'),
            'publications' => $this->publications(...),
        ];
    }

    /** @return iterable<int, array{0: string, 1: string|null}> */
    private function pages(): iterable
    {
        yield [url('/'), null];
        foreach (PageController::indexable() as $slug) {
            yield [url($slug), null];
        }
        yield [route('contact'), null];
        foreach (Post::query()->published()->newest()->get(['slug', 'updated_at']) as $n => $post) {
            if ($n === 0) {
                yield [route('blog.index'), null];
            }
            yield [route('blog.show', $post->slug), $post->updated_at?->toDateString()];
        }
        foreach (['tools', 'tools.h-index', 'tools.citation'] as $tool) {
            yield [route($tool), null];
        }

        if (PartnerOffer::query()->running()->exists()) {
            yield [route('partners'), null];
        }

        // An empty directory is "noindex", and a closed one does not exist.
        foreach (array_keys(OrganizationDirectoryController::DIRECTORIES) as $directory) {
            $types = array_map(strval(...), array_keys(OrganizationDirectoryController::types($directory)));
            if (page_exists('/'.$directory) && Organization::query()->public()->whereHas('type', fn ($q) => $q->whereIn('code', $types))->exists()) {
                yield [route('directory.'.$directory), null];
            }
        }
    }

    /** @return iterable<int, array{0: string, 1: null}> no date: it would also change with things the member keeps private */
    private function profiles(): iterable
    {
        $rows = IndividualProfile::query()->with(['user.preferences', 'user.academicRoles', 'sectionVisibility'])->where('visibility', 'public')
            ->whereHas('user.preferences', fn ($q) => $q->where('indexing_opt_in', true))->lazyById(self::CHUNK);
        foreach ($rows as $profile) {
            if ($this->profiles->indexable($profile)) {
                yield [$profile->publicUrl(), null];
            }
        }
    }

    /** @return iterable<int, array{0: string, 1: string|null}> */
    private function organizations(string $kind): iterable
    {
        $special = ['journals' => ['academic_journal'], 'publishers' => ['journal_publisher', 'publishing_house']];
        $rows = Organization::query()->public()->claimed()->with('type')
            ->whereHas('type', fn ($q) => isset($special[$kind]) ? $q->whereIn('code', $special[$kind]) : $q->whereNotIn('code', array_merge(...array_values($special))))
            ->lazyById(self::CHUNK);
        foreach ($rows as $organization) {
            if ($this->organizations->indexable($organization)) {
                yield [route('organizations.show', $organization->slug), $organization->updated_at?->toAtomString()];
            }
        }
    }

    /** @return iterable<int, array{0: string, 1: string|null}> */
    private function publications(): iterable
    {
        $rows = Publication::query()->whereHas('claims', fn ($q) => $q->where('status', 'confirmed'))->lazyById(self::CHUNK);
        foreach ($rows as $publication) {
            if ($this->publications->indexable($publication)) {
                yield [$publication->publicUrl(), $publication->updated_at?->toAtomString()];
            }
        }
    }
}
