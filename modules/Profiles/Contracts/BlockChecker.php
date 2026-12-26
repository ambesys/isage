<?php

namespace Modules\Profiles\Contracts;

/** A block works in both directions: neither member sees the other. Provided by the Networking module. */
interface BlockChecker
{
    /** @return array<int, int> user IDs this member blocked or was blocked by */
    public function hiddenFrom(int $userId): array;

    /** Did the first member block the second? */
    public function has(int $blockerId, int $blockedId): bool;
}
