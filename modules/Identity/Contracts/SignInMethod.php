<?php

namespace Modules\Identity\Contracts;

use Modules\Identity\Models\User;

/** Another way to sign in that lives in a later module. Tag it "sign-in-methods" to show it under Settings → Security. */
interface SignInMethod
{
    public function key(): string;

    /** @return array<string, mixed> with at least "enabled" and "connected_at" */
    public function status(User $user): array;
}
