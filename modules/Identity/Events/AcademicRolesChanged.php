<?php

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Identity\Models\User;

/** Consumed by Membership: the category follows the primary role (D3). */
class AcademicRolesChanged
{
    use Dispatchable;

    public function __construct(public readonly User $user) {}
}
