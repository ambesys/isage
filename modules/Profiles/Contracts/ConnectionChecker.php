<?php

namespace Modules\Profiles\Contracts;

/**
 * Answered by the Networking module. Without it, nobody is connected, so
 * connections-only content is visible to its owner only.
 */
interface ConnectionChecker
{
    public function connected(int $userA, int $userB): bool;
}
