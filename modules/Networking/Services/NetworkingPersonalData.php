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

    /** Only what the member did. Who blocked or follows them is the other member's data. */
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
        ];
    }

    public function files(int $userId): array
    {
        return [];
    }

    public function anonymise(int $userId): void
    {
        DB::table('blocks')->where('blocker_id', $userId)->orWhere('blocked_id', $userId)->delete();
        DB::table('follows')->where('follower_id', $userId)->orWhere('user_id', $userId)->delete();
    }
}
