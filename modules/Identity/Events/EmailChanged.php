<?php

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Identity\Models\EmailChange;
use Modules\Identity\Models\User;

/** The member confirmed the new address. The account already has it. */
class EmailChanged
{
    use Dispatchable;

    public function __construct(public readonly User $user, public readonly EmailChange $change) {}
}
