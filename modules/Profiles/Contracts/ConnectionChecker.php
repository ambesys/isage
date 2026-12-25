<?php

namespace Modules\Profiles\Contracts;

/**
 * "Connections only" visibility needs the Networking module (Phase 5a). Until
 * then the default binding answers "not connected", so connections-only
 * content is visible to its owner only — the safe default.
 */
interface ConnectionChecker
{
    public function connected(int $userA, int $userB): bool;
}
