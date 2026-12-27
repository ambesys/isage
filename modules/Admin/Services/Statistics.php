<?php

namespace Modules\Admin\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Organizations\Models\Organization;

/**
 * Totals for staff. Test accounts are left out. Publication counts describe the
 * platform and are never shown per member or used to compare people (PRD Part 18).
 */
class Statistics
{
    /** @var array<string, array{0: string, 1: string}> metric => group and label */
    public const METRICS = [
        'members_active' => ['Members', 'Active members'],
        'members_signed_in_30d' => ['Members', 'Signed in during the last 30 days'],
        'profiles_public' => ['Members', 'Public profiles'],
        'members_affiliation_confirmed' => ['Verification', 'Members with a confirmed affiliation'],
        'members_credential_reviewed' => ['Verification', 'Members with a reviewed degree, position or certification'],
        'members_authorship_reviewed' => ['Verification', 'Members with a reviewed authorship'],
        'organizations_active' => ['Organizations and publications', 'Organizations with a representative'],
        'publications_linked' => ['Organizations and publications', 'Publications listed by members'],
        'connections' => ['Community', 'Connections'],
        'collaborations_open' => ['Community', 'Open collaboration requests'],
    ];

    /** @return array<string, int> */
    public function now(): array
    {
        $approved = fn (array $types): int => DB::table('verification_claims as c')
            ->join('verification_requests as r', 'r.id', '=', 'c.verification_request_id')
            ->where('r.subject_type', 'user')->where('c.status', 'approved')->whereIn('c.claim_type', $types)
            ->where(fn ($q) => $q->whereNull('c.expires_at')->orWhere('c.expires_at', '>', now()))
            ->whereIn('r.subject_id', $this->members()->select('id'))
            ->distinct()->count('r.subject_id');

        return [
            'members_active' => $this->members()->count(),
            'members_signed_in_30d' => $this->members()->where('last_login_at', '>=', now()->subDays(30))->count(),
            'profiles_public' => DB::table('individual_profiles')->where('visibility', 'public')->whereNull('hidden_at')->whereIn('user_id', $this->members()->select('id'))->count(),
            'members_affiliation_confirmed' => $approved(['email_domain', 'affiliation']),
            'members_credential_reviewed' => $approved(['degree', 'appointment', 'professional_cert']),
            'members_authorship_reviewed' => $approved(['authorship']),
            'organizations_active' => Organization::query()->claimed()->where('status', 'active')->where('is_demo', false)->count(),
            'publications_linked' => DB::table('publication_claims')->whereIn('user_id', $this->members()->select('id'))->distinct()->count('publication_id'),
            'connections' => DB::table('connections')->whereIn('user_low_id', $this->members()->select('id'))->whereIn('user_high_id', $this->members()->select('id'))->count(),
            'collaborations_open' => DB::table('collaboration_requests')->where('status', 'open')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->whereIn('user_id', $this->members()->select('id'))->count(),
        ];
    }

    /** Keeps today's totals, because deleted accounts would otherwise change the past. */
    public function record(): int
    {
        $date = now()->toDateString();
        $rows = collect($this->now())->map(fn (int $value, string $metric) => ['date' => $date, 'metric' => $metric, 'value' => $value])->values()->all();
        DB::table('statistics_daily')->upsert($rows, ['date', 'metric'], ['value']);

        return count($rows);
    }

    /** @return array{date: string, values: array<string, int>}|null the totals kept 30 days ago, or up to a week before that */
    public function earlier(): ?array
    {
        $date = DB::table('statistics_daily')->whereBetween('date', [now()->subDays(37)->toDateString(), now()->subDays(30)->toDateString()])->max('date');

        return $date === null ? null : [
            'date' => CarbonImmutable::parse($date)->isoFormat('D MMM YYYY'),
            'values' => DB::table('statistics_daily')->whereDate('date', $date)->pluck('value', 'metric')->map(fn ($value) => (int) $value)->all(),
        ];
    }

    /** @return array<int, array{week: string, total: int}> new accounts that still exist, by week, starting on Monday */
    public function registrations(int $weeks = 12): array
    {
        $first = CarbonImmutable::now()->startOfWeek()->subWeeks($weeks - 1);
        $counts = array_fill(0, $weeks, 0);
        $days = User::query()->where('is_demo', false)->where('created_at', '>=', $first)
            ->toBase()->selectRaw('date(created_at) as day, count(*) as total')->groupByRaw('date(created_at)')->pluck('total', 'day');
        foreach ($days as $day => $total) {
            $counts[intdiv((int) $first->diffInDays(CarbonImmutable::parse($day)), 7)] += (int) $total;
        }

        return array_map(fn (int $i) => ['week' => $first->addWeeks($i)->isoFormat('D MMM'), 'total' => $counts[$i]], array_keys($counts));
    }

    /** @return array{joined: int, returned: int} members who joined 30 to 120 days ago, and how many of them signed in recently */
    public function returning(): array
    {
        $joined = fn () => $this->members()->whereBetween('created_at', [now()->subDays(120), now()->subDays(30)]);

        return ['joined' => $joined()->count(), 'returned' => $joined()->where('last_login_at', '>=', now()->subDays(30))->count()];
    }

    /** @return Builder<User> */
    private function members(): Builder
    {
        return User::query()->where('status', 'active')->whereNotNull('email_verified_at')->where('is_demo', false);
    }
}
