<?php

namespace Modules\Profiles\Services;

use Modules\Profiles\Contracts\ConnectionChecker;

/** Used when the Networking module is not there. */
class NoConnections implements ConnectionChecker
{
    public function connected(int $userA, int $userB): bool
    {
        return false;
    }
}
