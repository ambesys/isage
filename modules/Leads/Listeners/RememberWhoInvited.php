<?php

namespace Modules\Leads\Listeners;

use Illuminate\Auth\Events\Registered;
use Modules\Identity\Models\User;
use Modules\Leads\Models\InvitedMember;
use Modules\Leads\Services\PersonalInvitations;

class RememberWhoInvited
{
    public function handle(Registered $event): void
    {
        if (! request()->hasSession() || ! $event->user instanceof User) {
            return;
        }
        $by = request()->session()->pull(PersonalInvitations::SESSION_KEY)['by'] ?? null;
        // The account may have been closed since the link was opened.
        if (is_int($by) && User::query()->whereKey($by)->first()?->isActive()) {
            InvitedMember::query()->firstOrCreate(['user_id' => $event->user->id], ['invited_by' => $by]);
        }
    }
}
