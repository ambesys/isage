<?php

namespace Modules\Notifications\Listeners;

use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Events\ContactMessageReceived;
use Modules\Platform\Models\SupportTicket;

class TellStaffAboutContactMessage
{
    /** Without the sender or the text: those stay behind the staff sign-in. */
    public function handle(ContactMessageReceived $event): void
    {
        Notification::send(User::permission('support.tickets')->get(), new PlatformNotice(
            'contact_message', 'New message from the contact form', ['Subject area: '.SupportTicket::CATEGORIES[$event->ticket->category].'.'],
            'Read the message', url('/admin/messages/'.$event->ticket->ulid),
        ));
    }
}
