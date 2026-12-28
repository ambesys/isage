<?php

namespace Modules\Shared\Contracts;

/** The member's ID, certificate and card as one panel. For modules that may not use the Membership module. */
interface MemberPass
{
    /** @return array<string, mixed>|null */
    public function for(int $userId): ?array;
}
