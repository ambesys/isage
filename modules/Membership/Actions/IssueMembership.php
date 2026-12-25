<?php

namespace Modules\Membership\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Membership\Enums\HolderType;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Jobs\GenerateCertificate;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\MembershipStatusHistory;
use Modules\Membership\Services\MembershipNotifier;
use Modules\Membership\Services\MembershipTypes;
use Modules\Organizations\Models\Organization;
use Modules\Platform\Services\Audit;
use Modules\Platform\Services\PublicIdAllocator;
use Modules\Shared\Enums\PublicIdKind;
use RuntimeException;

/**
 * pending → active: sets the category, allocates the permanent public ID,
 * writes history + audit, then queues the certificate and notifications.
 * Idempotent: an already-issued membership is returned unchanged.
 */
class IssueMembership
{
    public function __construct(
        private readonly PublicIdAllocator $allocator,
        private readonly MembershipTypes $types,
        private readonly Audit $audit,
        private readonly MembershipNotifier $notifier,
    ) {}

    public function forUser(User $user): Membership
    {
        $membership = Membership::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['holder_type' => HolderType::Individual, 'membership_type_id' => $this->types->forUser($user)->id, 'status' => MembershipStatus::Pending],
        );

        return $this->issue($membership, 'email_verified');
    }

    public function forOrganization(Organization $organization, ?int $actorUserId = null): Membership
    {
        if (! Organization::query()->claimed()->whereKey($organization->id)->exists()) {
            throw new RuntimeException('An unclaimed organization cannot receive a membership (D6).');
        }

        $membership = Membership::query()->firstOrCreate(
            ['organization_id' => $organization->id],
            ['holder_type' => HolderType::Organization, 'membership_type_id' => $this->types->forOrganization($organization)->id, 'status' => MembershipStatus::Pending],
        );

        return $this->issue($membership, 'organization_claim_approved', $actorUserId);
    }

    public function issue(Membership $membership, string $reasonCode, ?int $actorUserId = null): Membership
    {
        $issued = DB::transaction(function () use ($membership, $reasonCode, $actorUserId) {
            /** @var Membership $locked */
            $locked = Membership::query()->whereKey($membership->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== MembershipStatus::Pending) {
                return null;
            }

            // The category follows the primary role / organization type (D3); see SyncMembershipCategory.
            $type = $locked->isIndividual() ? $this->types->forUser($locked->user) : $this->types->forOrganization($locked->organization);
            $publicId = $this->allocator->allocate($locked->isIndividual() ? PublicIdKind::Person : PublicIdKind::Organization);

            $locked->forceFill([
                'membership_type_id' => $type->id,
                'public_id' => $publicId,
                'status' => MembershipStatus::Active,
                'activated_at' => now(),
                'display_name_snapshot' => $locked->holderName(),
            ])->save();

            MembershipStatusHistory::query()->create([
                'membership_id' => $locked->id, 'from_status' => MembershipStatus::Pending->value, 'to_status' => MembershipStatus::Active->value,
                'reason_code' => $reasonCode, 'actor_user_id' => $actorUserId,
            ]);

            $this->audit->record('membership.issued', $locked, ['public_id' => $publicId, 'type' => $type->code], $actorUserId, $actorUserId ? 'admin' : 'system');

            return $locked;
        }, attempts: 5); // two sign-ups drawing the same ID can deadlock on MySQL; retry

        if ($issued === null) {
            return $membership->refresh();
        }

        GenerateCertificate::dispatch($issued->id, 'issued');
        $this->notifier->activated($issued);

        return $issued;
    }
}
