<?php

namespace Modules\Profiles\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Support\ViewerContext;

/** Counts how often a profile is opened. Only totals per day are stored, never who looked. Only the owner sees them. */
class ProfileViews
{
    public const DAYS = 30;

    public const KEEP_DAYS = 365;

    private const SESSION_KEY = 'profiles_seen';

    private const NOT_PEOPLE = '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|monitor|uptime|headless|lighthouse|curl|wget|python|java\/|go-http|okhttp|axios|node-fetch|scrapy/i';

    public function record(Request $request, IndividualProfile $profile, ViewerContext $viewer): void
    {
        $agent = (string) $request->userAgent();
        $loadedAhead = str_contains(strtolower($request->header('Sec-Purpose', '').$request->header('Purpose', '')), 'prefetch');
        if ($viewer->isOwner || ! $request->isMethod('GET') || $loadedAhead || $agent === '' || preg_match(self::NOT_PEOPLE, $agent)) {
            return;
        }

        // Once a day per browser session.
        $today = now()->toDateString();
        $seen = $request->session()->get(self::SESSION_KEY);
        $ids = is_array($seen) && ($seen['on'] ?? null) === $today ? $seen['ids'] : [];
        if (in_array($profile->id, $ids, true)) {
            return;
        }
        $request->session()->put(self::SESSION_KEY, ['on' => $today, 'ids' => array_slice([...$ids, $profile->id], -200)]);

        $day = ['user_id' => $profile->user_id, 'viewed_on' => $today];
        DB::table('profile_views')->insertOrIgnore($day);
        DB::table('profile_views')->where($day)->increment($viewer->isMember ? 'members' : 'visitors');
    }

    /** @return array{days: int, total: int, members: int, visitors: int} */
    public function recent(int $userId): array
    {
        $sums = DB::table('profile_views')->where('user_id', $userId)->where('viewed_on', '>', now()->subDays(self::DAYS)->toDateString())
            ->selectRaw('coalesce(sum(members), 0) as members, coalesce(sum(visitors), 0) as visitors')->first();
        [$members, $visitors] = [(int) ($sums->members ?? 0), (int) ($sums->visitors ?? 0)];

        return ['days' => self::DAYS, 'total' => $members + $visitors, 'members' => $members, 'visitors' => $visitors];
    }
}
