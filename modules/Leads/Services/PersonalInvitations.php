<?php

namespace Modules\Leads\Services;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\User;
use Modules\Leads\Models\InvitedMember;
use Modules\Leads\Models\InviteLink;
use Modules\Shared\Contracts\PersonalInvitation;

class PersonalInvitations implements PersonalInvitation
{
    public const SESSION_KEY = 'personal_invitation';

    /** Without 0, 1, i, l and o, which look alike. */
    private const LETTERS = 'abcdefghjkmnpqrstuvwxyz23456789';

    public function for(int $userId): ?array
    {
        if (! settings('registration.open')) {
            return null;
        }
        // createOrFirst: two tabs opened at once get the same link.
        $link = InviteLink::query()->where('user_id', $userId)->first() ?? InviteLink::query()->createOrFirst(['user_id' => $userId], ['code' => $this->code()]);

        return ['url' => route('personal-invitation', $link->code), 'joined' => $this->joined($userId)];
    }

    /** Only active accounts with a confirmed address count. */
    public function joined(?int $by = null): int
    {
        return InvitedMember::query()->when($by !== null, fn ($q) => $q->where('invited_by', $by))
            ->whereIn('user_id', DB::table('users')->select('id')->where('status', AccountStatus::Active->value)->whereNotNull('email_verified_at'))->count();
    }

    /** The member behind a link, while their account is active. */
    public function inviter(string $code): ?User
    {
        $user = InviteLink::query()->with('user')->firstWhere('code', $code)?->user;

        return $user?->isActive() ? $user : null;
    }

    private function code(): string
    {
        return implode('', array_map(fn (): string => self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)], range(1, 10)));
    }
}
