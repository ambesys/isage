<?php

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Identity\Models\User;

/**
 * Data export / account deletion milestones. The Notifications module turns
 * these into messages (Identity does not depend on Notifications).
 *
 * $stage: export_ready | deletion_scheduled | deletion_cancelled | deletion_completed
 * For deletion_completed the account is already anonymised, so the original
 * address is passed in $email.
 */
class DataRequestUpdated
{
    use Dispatchable;

    /** @param array<string, mixed> $context */
    public function __construct(
        public readonly string $stage,
        public readonly ?User $user,
        public readonly array $context = [],
        public readonly ?string $email = null,
    ) {}
}
