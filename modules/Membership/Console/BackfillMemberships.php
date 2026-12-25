<?php

namespace Modules\Membership\Console;

use Illuminate\Console\Command;
use Modules\Identity\Models\User;
use Modules\Membership\Actions\IssueMembership;
use Modules\Organizations\Models\Organization;

/**
 * Issues memberships to members verified before Phase 2 and to approved
 * organizations without one. Unclaimed ROR imports never get an ID (D6).
 * Safe to run repeatedly.
 */
class BackfillMemberships extends Command
{
    protected $signature = 'membership:backfill';

    protected $description = 'Issue public IDs to verified members and approved organizations that have none';

    public function handle(IssueMembership $issue): int
    {
        $users = 0;
        User::query()->whereNotNull('email_verified_at')->where('status', 'active')
            ->whereNotIn('id', fn ($q) => $q->select('user_id')->from('memberships')->whereNotNull('user_id')->whereNotNull('public_id'))
            ->orderBy('id')->each(function (User $user) use ($issue, &$users) {
                $issue->forUser($user);
                $users++;
            });

        $orgs = 0;
        Organization::query()->claimed()->where('status', 'active')
            ->whereNotIn('id', fn ($q) => $q->select('organization_id')->from('memberships')->whereNotNull('organization_id'))
            ->orderBy('id')->each(function (Organization $organization) use ($issue, &$orgs) {
                $issue->forOrganization($organization);
                $orgs++;
            });

        $this->info("Issued {$users} individual and {$orgs} organization memberships.");

        return self::SUCCESS;
    }
}
