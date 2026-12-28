<?php

namespace Modules\Leads\Listeners;

use Modules\Identity\Events\EmailChanged;
use Modules\Leads\Models\Lead;

/** Both addresses belong to a member now: neither is invited, and both are found when the account is deleted. */
class FollowEmailChange
{
    public function handle(EmailChanged $event): void
    {
        $leads = fn () => Lead::query()->whereIn('email', [mb_strtolower($event->change->old_email), mb_strtolower($event->change->new_email)]);
        $leads()->update(['user_id' => $event->user->id]);
        $leads()->where('status', 'new')->update(['status' => 'joined', 'joined_at' => now(), 'invite_queued_at' => null]);
    }
}
