<?php

namespace Modules\Leads\Listeners;

use Illuminate\Auth\Events\Registered;
use Modules\Identity\Models\User;
use Modules\Leads\Http\Controllers\InvitationController;
use Modules\Leads\Models\Lead;

/** Someone who followed an invitation may sign up with another address. Either way we stop inviting them. */
class LinkInvitationToAccount
{
    public function handle(Registered $event): void
    {
        if (! request()->hasSession() || ! $event->user instanceof User) {
            return;
        }
        $lead = request()->session()->pull(InvitationController::SESSION_KEY);
        if (is_string($lead)) {
            Lead::query()->where('ulid', $lead)->whereNull('user_id')->toBase()->update(['user_id' => $event->user->id, 'invite_queued_at' => null]);
        }
    }
}
