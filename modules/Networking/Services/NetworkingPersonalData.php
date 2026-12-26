<?php

namespace Modules\Networking\Services;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Contracts\PersonalDataContributor;

class NetworkingPersonalData implements PersonalDataContributor
{
    public function key(): string
    {
        return 'network';
    }

    /** Not who blocked or follows them: that is the other member's data. A declined request looks unanswered to the one who sent it. */
    public function export(int $userId): array
    {
        return [
            'blocked_members' => DB::table('blocks')->join('individual_profiles', 'individual_profiles.user_id', '=', 'blocks.blocked_id')
                ->where('blocker_id', $userId)->orderBy('blocks.created_at')
                ->get(['individual_profiles.display_name as name', 'blocks.created_at as blocked_at'])->map(fn ($b) => (array) $b)->all(),
            'following_members' => DB::table('follows')->join('individual_profiles', 'individual_profiles.user_id', '=', 'follows.user_id')
                ->where('follower_id', $userId)->orderBy('follows.id')
                ->get(['individual_profiles.display_name as name', 'follows.created_at as since'])->map(fn ($f) => (array) $f)->all(),
            'following_organizations' => DB::table('follows')->join('organizations', 'organizations.id', '=', 'follows.organization_id')
                ->where('follower_id', $userId)->orderBy('follows.id')
                ->get(['organizations.official_name as name', 'follows.created_at as since'])->map(fn ($f) => (array) $f)->all(),
            'connections' => DB::table('connections')->join('individual_profiles', fn ($j) => $j->on('individual_profiles.user_id', '=', 'connections.user_low_id')->orOn('individual_profiles.user_id', '=', 'connections.user_high_id'))
                ->where(fn ($q) => $q->where('user_low_id', $userId)->orWhere('user_high_id', $userId))->where('individual_profiles.user_id', '!=', $userId)->orderBy('connected_at')
                ->get(['individual_profiles.display_name as name', 'connected_at as since'])->map(fn ($c) => (array) $c)->all(),
            'connection_requests_sent' => $this->requests('requester_id', 'recipient_id', $userId, ['pending', 'declined', 'withdrawn'], ['pending' => 'waiting', 'declined' => 'waiting']),
            'connection_requests_received' => $this->requests('recipient_id', 'requester_id', $userId, ['pending', 'declined'], []),
        ];
    }

    /**
     * @param  array<int, string>  $statuses
     * @param  array<string, string>  $shownAs
     * @return array<int, array<string, mixed>>
     */
    private function requests(string $mine, string $theirs, int $userId, array $statuses, array $shownAs): array
    {
        return DB::table('connection_requests')->join('individual_profiles', 'individual_profiles.user_id', '=', 'connection_requests.'.$theirs)
            ->where($mine, $userId)->whereIn('status', $statuses)->orderBy('asked_at')
            ->get(['individual_profiles.display_name as name', 'reason', 'status', 'asked_at'])
            ->map(fn ($r) => ['name' => $r->name, 'reason' => Connections::REASONS[$r->reason] ?? null, 'status' => $shownAs[$r->status] ?? $r->status, 'asked_at' => $r->asked_at])->all();
    }

    public function files(int $userId): array
    {
        return [];
    }

    public function anonymise(int $userId): void
    {
        DB::table('connections')->where('user_low_id', $userId)->orWhere('user_high_id', $userId)->delete();
        DB::table('connection_requests')->where('requester_id', $userId)->orWhere('recipient_id', $userId)->delete();
        DB::table('blocks')->where('blocker_id', $userId)->orWhere('blocked_id', $userId)->delete();
        DB::table('follows')->where('follower_id', $userId)->orWhere('user_id', $userId)->delete();
    }
}
