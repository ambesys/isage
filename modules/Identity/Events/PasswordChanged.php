<?php

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Identity\Models\User;

/** A signed-in member changed their password (password resets fire Laravel's PasswordReset). */
class PasswordChanged
{
    use Dispatchable;

    public function __construct(public readonly User $user) {}
}
