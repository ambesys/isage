<?php

namespace Modules\Leads\Listeners;

use Illuminate\Auth\Events\Verified;
use Modules\Identity\Models\User;
use Modules\Leads\Models\Lead;

/** Only once the address is verified: anyone can type someone else's. */
class MarkLeadAsJoined
{
    public function handle(Verified $event): void
    {
        if ($event->user instanceof User) {
            $user = $event->user;
            Lead::query()->where(fn ($q) => $q->where('email', mb_strtolower($user->email))->orWhere('user_id', $user->id))->where('status', 'new')
                ->update(['status' => 'joined', 'joined_at' => now(), 'invite_queued_at' => null]);
        }
    }
}
