<?php

namespace Modules\Leads\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Enums\AccountStatus;

/** How many people joined through each member's link, for staff. Not who: nobody is told that. */
class ThankList
{
    /** From this score on, somebody really started a profile. Keeps made-up accounts from counting. */
    public const STARTED = 50;

    /** @return LengthAwarePaginator<int, \stdClass> */
    public function members(?int $days = null): LengthAwarePaginator
    {
        return DB::table('invited_members')
            ->join('users as joined', 'joined.id', '=', 'invited_members.user_id')
            ->leftJoin('individual_profiles as new', 'new.user_id', '=', 'joined.id')
            ->join('users as inviter', 'inviter.id', '=', 'invited_members.invited_by')
            ->leftJoin('individual_profiles as profile', 'profile.user_id', '=', 'inviter.id')
            ->leftJoin('user_preferences as choice', 'choice.user_id', '=', 'inviter.id')
            ->where('joined.status', AccountStatus::Active->value)->whereNotNull('joined.email_verified_at')
            ->where('inviter.status', AccountStatus::Active->value)
            ->when($days !== null, fn ($q) => $q->where('invited_members.created_at', '>=', now()->subDays((int) $days)))
            ->groupBy('inviter.id', 'inviter.ulid', 'inviter.name', 'profile.username', 'choice.thank_publicly')
            ->select('inviter.ulid', 'inviter.name', 'profile.username')
            ->selectRaw('coalesce(choice.thank_publicly, 0) as may_thank, count(*) as joined, sum(case when new.completeness_score >= ? then 1 else 0 end) as started', [self::STARTED])
            ->orderByDesc('started')->orderByDesc('joined')->orderBy('inviter.name')
            ->paginate(50);
    }
}
