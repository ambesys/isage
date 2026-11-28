<?php

namespace Modules\Platform\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HomeController
{
    public function __invoke(): View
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

        return view('public.home', ['stats' => $visibleStats]);
    }
}
