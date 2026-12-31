<?php

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Identity\Models\User;

/**
 * Fired inside the registration transaction. Listeners must be synchronous.
 */
class IndividualRegistered
{
    use Dispatchable;

    public function __construct(
        public readonly User $user,
        public readonly string $givenName,
        public readonly ?string $familyName,
        public readonly string $countryCode,
        public readonly ?string $title = null,
    ) {}
}
