<?php

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\User;

class AccountStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly User $user,
        public readonly AccountStatus $from,
        public readonly AccountStatus $to,
    ) {}
}
