<?php

namespace Modules\Platform\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Platform\Models\SupportTicket;

class ContactMessageReceived
{
    use Dispatchable;

    public function __construct(public readonly SupportTicket $ticket) {}
}
