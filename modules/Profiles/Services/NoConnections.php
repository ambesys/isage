<?php

namespace Modules\Profiles\Services;

use Modules\Profiles\Contracts\ConnectionChecker;

/** Default until the Networking module (Phase 5a) provides real connections. */
class NoConnections implements ConnectionChecker
{
    public function connected(int $userA, int $userB): bool
    {
        return false;
    }
}
