<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Platform\Models\MissingPage;
use Modules\Platform\Models\Redirect;
use Modules\Platform\Services\Audit;
use Modules\Platform\Services\MissingPages;
use Modules\Search\Seo\Addresses;
use Modules\Search\Seo\PageCheck;
use Modules\Search\Sitemaps\SitemapFiles;

/** What search engines may list, the sitemaps, and addresses that lead nowhere. */
class SeoController
{
    public function index(Request $request, SitemapFiles $sitemaps, PageCheck $check, Addresses $addresses): Response
    {
        $current = $sitemaps->current();
        $builtAt = $current !== null ? Carbon::parse($current['built_at']) : null;
        $last = $check->last();

        return Inertia::render('Admin/Seo', [
            'status' => [
                'open' => site_indexable(),
                'production' => app()->isProduction(),
                'allowed' => (bool) settings('seo.allow_indexing'),
                'ai_answers' => (bool) settings('seo.allow_ai_answers'),
                'ai_training' => (bool) settings('seo.allow_ai_training'),
            ],
            'sitemap' => [
                'url' => route('sitemaps.index'),
                'built' => $builtAt?->diffForHumans(),
                // They are written every hour.
                'late' => site_indexable() && ($builtAt === null || $builtAt->lt(now()->subHours(3))),
                'counts' => $current['counts'] ?? [],
            ],
            'check' => $last === null ? null : ['checked' => Carbon::parse($last['checked_at'])->diffForHumans()] + $last,
            'missing' => MissingPage::query()->orderByDesc('from_own_pages')->orderByDesc('from_search_engines')->orderByDesc('from_other_sites')->orderBy('id')->paginate(25)
                ->through(fn (MissingPage $p) => [
                    'ulid' => $p->ulid, 'path' => $p->path, 'own' => $p->from_own_pages, 'others' => $p->from_other_sites, 'search' => $p->from_search_engines,
                    'linked_on' => $p->linked_on, 'last' => $p->last_seen_at->diffForHumans(),
                ]),
            'redirects' => Redirect::query()->latest('id')->paginate(25, pageName: 'redirects')->through(fn (Redirect $r) => [
                'ulid' => $r->ulid, 'from' => $r->from_path, 'to' => $r->to_path, 'hits' => $r->hits, 'broken' => ! $addresses->works($r->to_path), 'unused' => $addresses->works($r->from_path),
            ]),
            'former' => $addresses->brokenFormer(20),
            'can' => ['run' => $request->user()->can('seo.run_sitemaps')],
        ]);
    }

    public function run(string $task): RedirectResponse
    {
        if ($task === 'sitemaps' && ! site_indexable()) {
            return back()->with('error', 'This site is hidden from search engines, so it has no sitemaps.');
        }
        Artisan::queue(['check' => 'seo:check', 'sitemaps' => 'sitemaps:build'][$task]);

        return back()->with('success', 'Started. Reload this page in a minute to see the result.');
    }

    public function store(Request $request, Addresses $addresses, Audit $audit): RedirectResponse
    {
        $data = $request->validate(['from' => ['required', 'string', 'max:191'], 'to' => ['required', 'string', 'max:191']]);
        [$from, $to] = [$this->path($data['from'], 'from'), $this->path($data['to'], 'to')];
        $error = match (true) {
            $from === '/' || MissingPages::isClosed($from) => ['from' => 'Addresses of members, IDs and signed-in areas cannot be redirected.'],
            $addresses->works($from) => ['from' => 'This address has a page, so a redirect would do nothing.'],
            Redirect::query()->where('from_path', $from)->exists() => ['from' => 'This address already has a redirect. Remove that one first.'],
            MissingPages::isClosed($to) && ! str_starts_with($to, '/profile/') || ! $addresses->works($to) => ['to' => 'Visitors find no page at this address.'],
            default => null,
        };
        if ($error !== null) {
            throw ValidationException::withMessages($error);
        }

        $redirect = Redirect::query()->create(['from_path' => $from, 'to_path' => $to, 'created_by' => $request->user()->id]);
        MissingPage::query()->where('path', $from)->delete();
        $audit->record('redirect.created', $redirect, ['from' => $from, 'to' => $to]);

        return back()->with('success', 'Redirect added.');
    }

    public function destroy(Redirect $redirect, Audit $audit): RedirectResponse
    {
        $audit->record('redirect.deleted', $redirect, ['from' => $redirect->from_path, 'to' => $redirect->to_path]);
        $redirect->delete();

        return back()->with('success', 'Redirect removed.');
    }

    public function dismiss(MissingPage $page): RedirectResponse
    {
        $page->delete();

        return back()->with('success', 'Removed from the list. It comes back if someone follows a link to it again.');
    }

    /** People paste the whole address. Only this site's own host is accepted. */
    private function path(string $input, string $field): string
    {
        $parts = parse_url(trim($input));
        $own = is_array($parts) && (! isset($parts['host']) || strcasecmp($parts['host'], (string) parse_url(url('/'), PHP_URL_HOST)) === 0);
        $path = $own ? '/'.trim($parts['path'] ?? '', '/') : '';
        if (! $own || str_starts_with(trim($input), '//') || ! MissingPages::isPath($path)) {
            throw ValidationException::withMessages([$field => 'Enter an address on this site, for example /journals.']);
        }

        return $path;
    }
}
