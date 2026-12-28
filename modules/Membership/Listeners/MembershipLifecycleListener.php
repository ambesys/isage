<?php

namespace Modules\Membership\Listeners;

use Illuminate\Auth\Events\Verified;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Events\AcademicRolesChanged;
use Modules\Identity\Events\AccountStatusChanged;
use Modules\Identity\Events\IndividualRegistered;
use Modules\Identity\Events\NameChangeDecided;
use Modules\Identity\Models\User;
use Modules\Membership\Actions\ChangeMembershipStatus;
use Modules\Membership\Actions\IssueMembership;
use Modules\Membership\Actions\SyncMembershipCategory;
use Modules\Membership\Enums\HolderType;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Jobs\GenerateCertificate;
use Modules\Membership\Models\Membership;
use Modules\Membership\Services\MembershipTypes;
use Modules\Organizations\Events\OrganizationApproved;
use Modules\Organizations\Events\OrganizationsMerged;
use Modules\Organizations\Events\OrganizationTypeChanged;

/**
 * Connects Identity/Organizations events to the membership lifecycle.
 * All handlers are synchronous; certificate generation is queued.
 */
class MembershipLifecycleListener
{
    public function __construct(
        private readonly IssueMembership $issue,
        private readonly ChangeMembershipStatus $status,
        private readonly MembershipTypes $types,
        private readonly SyncMembershipCategory $category,
    ) {}

    /** Runs inside the registration transaction. */
    public function registered(IndividualRegistered $event): void
    {
        Membership::query()->firstOrCreate(
            ['user_id' => $event->user->id],
            ['holder_type' => HolderType::Individual, 'membership_type_id' => $this->types->forUser($event->user)->id, 'status' => MembershipStatus::Pending],
        );
    }

    public function verified(Verified $event): void
    {
        if ($event->user instanceof User && $event->user->isActive()) {
            $this->issue->forUser($event->user);
        }
    }

    /** A first certificate may have waited for a printable name. An existing one updates when it is opened. */
    public function nameChangeDecided(NameChangeDecided $event): void
    {
        $membership = $event->approved() ? Membership::query()->where('user_id', $event->change->user_id)->first() : null;
        if ($membership?->status === MembershipStatus::Active && ! $membership->currentCertificate()->exists()) {
            GenerateCertificate::dispatch($membership->id, 'name_change', $event->change->decided_by)->afterCommit();
        }
    }

    public function organizationApproved(OrganizationApproved $event): void
    {
        $this->issue->forOrganization($event->organization, auth()->id());
    }

    public function rolesChanged(AcademicRolesChanged $event): void
    {
        $this->category->handle(Membership::query()->where('user_id', $event->user->id)->first());
    }

    public function organizationTypeChanged(OrganizationTypeChanged $event): void
    {
        $this->category->handle(Membership::query()->where('organization_id', $event->organization->id)->first());
    }

    /** One institution, one membership. The public ID of a closed one is never used again. */
    public function organizationsMerged(OrganizationsMerged $event): void
    {
        $extra = Membership::query()->where('organization_id', $event->duplicate->id)->first();
        if ($extra === null) {
            return;
        }

        if (! Membership::query()->where('organization_id', $event->kept->id)->exists()) {
            $extra->update(['organization_id' => $event->kept->id]);
            $this->category->handle($extra->refresh());
            $event->moved['memberships'] = 1;
        } elseif ($extra->status->canTransitionTo(MembershipStatus::Closed)) {
            $this->status->handle($extra, MembershipStatus::Closed, 'organization_merged', actorUserId: $event->staffId, notify: false);
            $event->moved['memberships_closed'] = 1;
        }
    }

    public function accountStatusChanged(AccountStatusChanged $event): void
    {
        $membership = Membership::query()->where('user_id', $event->user->id)->first();
        if (! $membership) {
            return;
        }

        if ($event->to === AccountStatus::Suspended && $membership->status === MembershipStatus::Active) {
            $this->status->handle($membership, MembershipStatus::Suspended, 'account_suspended', notify: false); // staff's decision is sent to the member

            return;
        }

        // Restore only a suspension that the account suspension caused; a separate membership decision stands.
        if ($event->from === AccountStatus::Suspended && $event->to === AccountStatus::Active
            && $membership->status === MembershipStatus::Suspended
            && $membership->history()->value('reason_code') === 'account_suspended') {
            $this->status->handle($membership, MembershipStatus::Active, 'account_restored', notify: false);
        }
    }
}
