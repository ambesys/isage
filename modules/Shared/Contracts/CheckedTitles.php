<?php

namespace Modules\Shared\Contracts;

/** Which part of the academic title that a member chose has been checked. Bound by the Verification module. */
interface CheckedTitles
{
    /** For example "Prof. Dr.", or "Dr." when only the doctorate was checked. Null: nothing to print. */
    public function for(int $userId): ?string;
}
