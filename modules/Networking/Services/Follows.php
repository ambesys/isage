<?php

namespace Modules\Networking\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;

/**
 * Who follows whom. A member sees who follows them, organizations do not, and
 * nobody sees the followers or the totals of someone else.
 */
class Follows
{
    public const MEMBER = 'user_id';

    public const ORGANIZATION = 'organization_id';

    private const TELL_AGAIN_AFTER_DAYS = 30;

    public function __construct(private readonly ProfileVisibility $visibility) {}

    public function has(int $followerId, string $kind, int $id): bool
    {
        return DB::table('follows')->where('follower_id', $followerId)->where($kind, $id)->exists();
    }

    /** Follows between members, newest first. */
    public function ofMembers(string $column, int $userId): Builder
    {
        return DB::table('follows')->where($column, $userId)->whereNotNull('user_id')->orderByDesc('id');
    }

    /** How many members, organizations and journals this member follows. */
    public function following(int $userId): int
    {
        return DB::table('follows')->where('follower_id', $userId)->count();
    }

    public function followMember(User $follower, IndividualProfile $profile): void
    {
        if ($this->add($follower->id, self::MEMBER, $profile->user_id)) {
            $this->tell($profile->user, $follower);
        }
    }

    public function followOrganization(User $follower, Organization $organization): void
    {
        $this->add($follower->id, self::ORGANIZATION, $organization->id);
    }

    public function unfollow(int $followerId, string $kind, int $id): void
    {
        DB::table('follows')->where('follower_id', $followerId)->where($kind, $id)->delete();
    }

    /** After a block, in both directions. */
    public function separate(int $a, int $b): void
    {
        $this->unfollow($a, self::MEMBER, $b);
        $this->unfollow($b, self::MEMBER, $a);
    }

    private function add(int $followerId, string $kind, int $id): bool
    {
        return DB::table('follows')->insertOrIgnore(['follower_id' => $followerId, $kind => $id, 'created_at' => now()]) === 1;
    }

    /** Not again when someone unfollows and follows, and not about a profile the member may not see. */
    private function tell(User $member, User $follower): void
    {
        $profile = IndividualProfile::query()->with('user')->where('user_id', $follower->id)->first();
        if ($profile === null || ! $this->visibility->canViewProfile(ViewerContext::for($member, $profile), $profile)
            || ! Cache::add("follow-told|{$member->id}|{$follower->id}", true, now()->addDays(self::TELL_AGAIN_AFTER_DAYS))) {
            return;
        }

        $member->notify(new PlatformNotice('new_follower', $profile->display_name.' follows you', ['Only you can see who follows you.'], 'See your followers', route('app.network.following')));
    }
}
