<?php

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Identity\Models\EmailChange;
use Modules\Identity\Models\User;

/** Someone with the old address said "This wasn't me". The account is secured and has the old address. */
class EmailChangeUndone
{
    use Dispatchable;

    /** @param bool $restored false when the change had not been confirmed yet */
    public function __construct(public readonly User $user, public readonly EmailChange $change, public readonly bool $restored) {}
}
