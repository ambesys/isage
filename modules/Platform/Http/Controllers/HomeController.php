<?php

namespace Modules\Platform\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Platform\Models\PageVersion;
use Modules\Platform\Pages\PageRenderer;
use Modules\Platform\Pages\PageTexts;
use Symfony\Component\Intl\Countries;

class HomeController
{
    public function __construct(private PageTexts $texts, private PageRenderer $renderer) {}

    public function __invoke(): View
    {
        return $this->render($this->texts->live('home'));
    }

    /** Also used for previews. */
    public function render(?PageVersion $version): View
    {
        // Real counts only. A statistic is shown only once it reaches the
        // admin-configured threshold — the homepage never shows invented numbers.
        $threshold = (int) settings('home.stats_threshold');

        $stats = Cache::remember('home.stats', now()->addMinutes(10), fn () => [
            'members' => DB::table('users')->where('status', 'active')->whereNotNull('email_verified_at')->whereNull('deleted_at')->count(),
            'organizations' => DB::table('organizations')->where('status', 'active')->whereNull('deleted_at')->count(),
            'countries' => DB::table('individual_profiles')->whereNotNull('country_code')->whereNull('deleted_at')->distinct()->count('country_code'),
        ]);

        $visibleStats = array_filter([
            'Members' => $stats['members'] >= $threshold ? $stats['members'] : null,
            'Organizations' => $stats['organizations'] >= $threshold ? $stats['organizations'] : null,
            'Countries represented' => $stats['members'] >= $threshold && $stats['countries'] > 0 ? $stats['countries'] : null,
        ]);

        // For the globe: only countries that visitors can already see on public profiles, and no numbers.
        $countries = Cache::remember('home.countries', now()->addMinutes(10), fn () => DB::table('search_documents')
            ->where('entity_type', 'person')->where('audience', 'public')->whereNotNull('country_code')
            ->distinct()->orderBy('country_code')->pluck('country_code')
            ->filter(fn (string $code) => Countries::exists($code))
            ->mapWithKeys(fn (string $code) => [$code => Countries::getName($code)])->all());

        return view('public.home', ['stats' => $visibleStats, 'countries' => $countries, 'text' => array_map($this->renderer->plain(...), $this->texts->content('home', $version)), 'jsonLd' => [
            [
                '@type' => 'Organization', '@id' => url('/').'#organization', 'name' => brand('name'), 'url' => url('/'), 'description' => brand('description'),
                'logo' => settings()->assetUrl('logo_light'), 'sameAs' => array_values(array_filter(settings()->group('social'))),
            ],
            [
                '@type' => 'WebSite', '@id' => url('/').'#website', 'name' => brand('name'), 'url' => url('/'), 'publisher' => ['@id' => url('/').'#organization'],
                'potentialAction' => page_exists('/search') ? ['@type' => 'SearchAction', 'target' => ['@type' => 'EntryPoint', 'urlTemplate' => url('/search').'?q={search_term_string}'], 'query-input' => 'required name=search_term_string'] : null,
            ],
        ]]);
    }
}
