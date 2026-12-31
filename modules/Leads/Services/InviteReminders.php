<?php

namespace Modules\Leads\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\User;
use Modules\Leads\Models\InvitedMember;
use Modules\Leads\Models\InviteLink;
use Modules\Notifications\Notifications\PlatformNotice;

/** One message per member, ever, about their own link for colleagues. Members can switch it off. */
class InviteReminders
{
    public const DAYS_AFTER_JOINING = 3;

    /** A day's share, so that many members at once do not mean many e-mails at once. */
    private const PER_DAY = 100;

    public function __construct(private readonly PersonalInvitations $invitations) {}

    /** @return int how many members were reminded */
    public function send(): int
    {
        if (! settings('registration.open')) {
            return 0;
        }

        $sent = 0;
        foreach ($this->due()->orderBy('id')->limit(self::PER_DAY)->get() as $user) {
            $this->invitations->for($user->id); // makes sure there is a link
            // Marked first: after a crash somebody may get no reminder, but never two.
            if (InviteLink::query()->where('user_id', $user->id)->whereNull('reminded_at')->update(['reminded_at' => now()]) === 0) {
                continue;
            }
            $user->notify(new PlatformNotice('invite_reminder', 'Know a colleague who should be here?', [
                'You have your own link to invite people you know. Membership is free, and you decide who gets the link: we never ask for their addresses.',
                'This is the only reminder we send about it.',
            ], 'Get my link', url('/app#invite')));
            $sent++;
        }

        return $sent;
    }

    /** @return Builder<User> */
    private function due(): Builder
    {
        return User::query()->where('status', AccountStatus::Active)
            ->where('email_verified_at', '<=', now()->subDays(self::DAYS_AFTER_JOINING))
            ->whereNotIn('id', InviteLink::query()->select('user_id')->whereNotNull('reminded_at'))
            ->whereNotIn('id', InvitedMember::query()->select('invited_by')); // they know already
    }
}
