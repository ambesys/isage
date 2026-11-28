<?php

namespace Modules\Organizations\Actions;

use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Platform\Services\Audit;

/**
 * Adds/removes organization representatives. Actors may only grant roles below
 * their own (owners may grant owner), and the last owner can never be removed.
 */
class ManageRepresentatives
{
    public function __construct(private readonly Audit $audit) {}

    public function add(Organization $organization, User $actor, string $email, OrgRole $role): OrganizationMember
    {
        $actorRole = $organization->roleOf($actor);
        $this->assertCanGrant($actorRole, $role);

        $target = User::query()->where('email', mb_strtolower(trim($email)))->first();
        if (! $target || ! $target->hasVerifiedEmail() || ! $target->isActive()) {
            throw ValidationException::withMessages(['email' => 'No active, verified member uses this e-mail address. They need to join first.']);
        }

        if ($organization->representatives()->where('user_id', $target->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'This member is already a representative.']);
        }

        $member = $organization->representatives()->create([
            'user_id' => $target->id,
            'role' => $role->value,
            'granted_via' => 'invite',
            'granted_by' => $actor->id,
        ]);

        $this->audit->record('organization.representative_added', $organization, ['user_id' => $target->id, 'role' => $role->value], $actor->id);

        return $member;
    }

    public function remove(Organization $organization, User $actor, OrganizationMember $member): void
    {
        $actorRole = $organization->roleOf($actor);
        $memberRole = OrgRole::from($member->role);

        $removingSelf = $member->user_id === $actor->id;
        if (! $removingSelf) {
            $this->assertCanGrant($actorRole, $memberRole);
        }

        if ($memberRole === OrgRole::Owner && $organization->representatives()->where('role', OrgRole::Owner->value)->count() <= 1) {
            throw ValidationException::withMessages(['member' => 'An organization must keep at least one owner.']);
        }

        $member->delete();
        $this->audit->record('organization.representative_removed', $organization, ['user_id' => $member->user_id, 'role' => $member->role], $actor->id);
    }

    private function assertCanGrant(?OrgRole $actorRole, OrgRole $target): void
    {
        $allowed = $actorRole === OrgRole::Owner
            || ($actorRole === OrgRole::Admin && $target->rank() < OrgRole::Admin->rank());

        if (! $allowed) {
            throw ValidationException::withMessages(['role' => 'You cannot manage a representative with this role.']);
        }
    }
}
