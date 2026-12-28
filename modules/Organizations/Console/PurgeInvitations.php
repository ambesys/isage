<?php

namespace Modules\Organizations\Console;

use Illuminate\Console\Command;
use Modules\Organizations\Models\OrganizationInvitation;

/** They hold the address of somebody who may not have an account. The privacy page names the period. */
class PurgeInvitations extends Command
{
    public const KEEP_DAYS = 90;

    protected $signature = 'organizations:purge-invitations';

    protected $description = 'Delete invitations to manage an organization 90 days after they expired or were answered';

    public function handle(): int
    {
        $limit = now()->subDays(self::KEEP_DAYS);
        $deleted = OrganizationInvitation::query()->where(fn ($q) => $q->where('expires_at', '<', $limit)
            ->orWhere('accepted_at', '<', $limit)->orWhere('declined_at', '<', $limit)->orWhere('revoked_at', '<', $limit))->delete();
        $this->info("Deleted {$deleted} invitations.");

        return self::SUCCESS;
    }
}
