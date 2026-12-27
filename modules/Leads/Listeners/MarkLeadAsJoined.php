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
            Lead::query()->where('email', mb_strtolower($event->user->email))->where('status', 'new')->update(['status' => 'joined', 'joined_at' => now()]);
        }
    }
}
