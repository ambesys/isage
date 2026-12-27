<?php

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Identity\Models\User;

/** A member can now sign in with an account at another company, or no longer can. */
class SignInAccountChanged
{
    use Dispatchable;

    public function __construct(public readonly User $user, public readonly string $provider, public readonly bool $connected) {}
}
