<?php

namespace Modules\Shared\Contracts;

/** For modules that may not use the Membership module. */
interface ActiveMemberships
{
    public function has(int $userId): bool;
}
