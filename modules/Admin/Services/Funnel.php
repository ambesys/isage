<?php

namespace Modules\Admin\Services;

use Illuminate\Support\Facades\DB;
use Modules\Leads\Services\ThankList;

/**
 * From invitation to a started profile, from our own records. Unlike page views, these
 * numbers contain no mail scanners or robots, and nobody is missing who rejected statistics.
 */
class Funnel
{
    public const DAYS = [7, 30, 90];

    /** How people came, in the order shown. The first that fits counts. */
    public const SOURCES = ['invitation' => 'Invitation e-mail', 'member' => "A member's link", 'other' => 'On their own'];

    /**
     * Accounts created in the period that still exist, and how far they got.
     *
     * @return array{invited: int, rows: list<array{source: string, label: string, accounts: int, confirmed: int, started: int, public: int}>}
     */
    public function since(int $days): array
    {
        $from = now()->subDays($days);
        $people = DB::table('users')->leftJoin('individual_profiles as p', 'p.user_id', '=', 'users.id')
            ->where('users.is_demo', false)->where('users.status', '!=', 'anonymized')->where('users.created_at', '>=', $from)
            ->selectRaw("case
                when exists (select 1 from leads l where l.email = users.email and l.invites_sent > 0) then 'invitation'
                when exists (select 1 from leads l where l.user_id = users.id and l.invites_sent > 0) then 'invitation'
                when exists (select 1 from invited_members i where i.user_id = users.id) then 'member'
                else 'other' end as source")
            ->selectRaw('case when users.email_verified_at is null then 0 else 1 end as confirmed')
            ->selectRaw('case when users.email_verified_at is not null and p.completeness_score >= ? then 1 else 0 end as started', [ThankList::STARTED])
            ->selectRaw("case when users.email_verified_at is not null and p.visibility = 'public' and p.hidden_at is null then 1 else 0 end as is_public");
        $found = DB::query()->fromSub($people, 'people')->groupBy('source')
            ->selectRaw('source, count(*) as accounts, sum(confirmed) as confirmed, sum(started) as started, sum(is_public) as public')->get()->keyBy('source');

        $rows = [];
        foreach (self::SOURCES as $source => $label) {
            $row = $found->get($source);
            $rows[] = ['source' => $source, 'label' => $label, 'accounts' => (int) ($row->accounts ?? 0), 'confirmed' => (int) ($row->confirmed ?? 0), 'started' => (int) ($row->started ?? 0), 'public' => (int) ($row->public ?? 0)];
        }

        return ['invited' => DB::table('leads')->where('last_invited_at', '>=', $from)->count(), 'rows' => $rows];
    }
}
