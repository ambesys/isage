<?php

namespace Modules\Organizations\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationInvitation;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Platform\Services\Audit;

/**
 * Invites and removes organization representatives. Actors may only grant
 * roles below their own (owners may grant owner), invitations must be
 * accepted by the invited person, and the last owner can never be removed.
 */
class ManageRepresentatives
{
    public function __construct(private readonly Audit $audit) {}

    /**
     * Invites someone by e-mail. Nothing is granted until the invited person,
     * signed in with that verified address, accepts.
     */
    public function invite(Organization $organization, User $actor, string $email, OrgRole $role): OrganizationInvitation
    {
        $this->assertCanGrant($organization->roleOf($actor), $role);

        $email = mb_strtolower(trim($email));
        $existing = User::query()->where('email', $email)->first();
        if ($existing && $organization->representatives()->where('user_id', $existing->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'This person is already a representative.']);
        }

        $token = Str::random(48);

        $invitation = DB::transaction(function () use ($organization, $actor, $email, $role, $token) {
            // A new invitation replaces any pending one for the same address.
            $organization->invitations()->pending()->where('email_hash', OrganizationInvitation::emailHash($email))->update(['revoked_at' => now()]);

            $invitation = $organization->invitations()->create([
                'email_enc' => $email,
                'email_hash' => OrganizationInvitation::emailHash($email),
                'role' => $role->value,
                'token_hash' => OrganizationInvitation::tokenHash($token),
                'invited_by' => $actor->id,
                'expires_at' => now()->addDays(OrganizationInvitation::VALID_DAYS),
            ]);

            $this->audit->record('organization.representative_invited', $organization, ['invitation' => $invitation->ulid, 'role' => $role->value], $actor->id);

            return $invitation;
        });

        $notice = new PlatformNotice('representative_invitation', 'Invitation to represent '.$organization->official_name, [
            $actor->name.' invited you to help manage '.$organization->official_name.' as '.$role->label().'.',
            'Sign in (or join, free) with this e-mail address to accept or decline. The invitation expires in '.OrganizationInvitation::VALID_DAYS.' days.',
        ], 'View invitation', url('/app/invitations/'.$token));

        $existing?->hasVerifiedEmail()
            ? $existing->notify($notice)
            : Notification::route('mail', $email)->notify($notice);

        return $invitation;
    }

    public function findByToken(string $token, User $user): OrganizationInvitation
    {
        $invitation = OrganizationInvitation::query()->with(['organization', 'inviter'])
            ->where('token_hash', OrganizationInvitation::tokenHash($token))->first();

        // Hidden (404) unless it is pending and addressed to the signed-in member's own address.
        abort_unless($invitation && $invitation->isPending() && hash_equals($invitation->email_hash, OrganizationInvitation::emailHash($user->email)), 404);

        return $invitation;
    }

    public function accept(OrganizationInvitation $invitation, User $user): OrganizationMember
    {
        if (! $user->hasVerifiedEmail() || ! $user->isActive()) {
            throw ValidationException::withMessages(['invitation' => 'Confirm your e-mail address and make sure your account is active first.']);
        }

        $organization = $invitation->organization;
        $existingOwners = User::query()->whereIn('id', $organization->representatives()->where('role', OrgRole::Owner->value)->pluck('user_id'))->get();

        $member = DB::transaction(function () use ($invitation, $user, $organization) {
            $member = OrganizationMember::query()->firstOrCreate(
                ['organization_id' => $organization->id, 'user_id' => $user->id],
                ['role' => $invitation->role, 'granted_via' => 'invite', 'granted_by' => $invitation->invited_by],
            );
            $invitation->forceFill(['accepted_at' => now(), 'accepted_user_id' => $user->id])->save();
            $this->audit->record('organization.representative_added', $organization, ['user_id' => $user->id, 'role' => $invitation->role, 'invitation' => $invitation->ulid], $user->id);

            return $member;
        });

        Notification::send($existingOwners, new PlatformNotice('organization_update', 'New representative for '.$organization->official_name, [
            $user->name.' accepted an invitation and is now '.OrgRole::from($invitation->role)->label().' of '.$organization->official_name.'.',
            'If you did not expect this, remove them from the workspace and contact us.',
        ], 'Open workspace', url('/app/org/'.$organization->ulid)));

        return $member;
    }

    public function decline(OrganizationInvitation $invitation, User $user): void
    {
        $invitation->forceFill(['declined_at' => now()])->save();
        $this->audit->record('organization.invitation_declined', $invitation->organization, ['invitation' => $invitation->ulid], $user->id);
    }

    public function revoke(Organization $organization, User $actor, OrganizationInvitation $invitation): void
    {
        abort_unless($invitation->organization_id === $organization->id && $invitation->isPending(), 404);
        $this->assertCanGrant($organization->roleOf($actor), OrgRole::from($invitation->role));

        $invitation->forceFill(['revoked_at' => now()])->save();
        $this->audit->record('organization.invitation_revoked', $organization, ['invitation' => $invitation->ulid], $actor->id);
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
