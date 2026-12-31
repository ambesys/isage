<?php

namespace Modules\Organizations\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Enums\OrganizationStatus;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Ror\FollowRorChanges;
use Modules\Platform\Services\Audit;

/**
 * Linked identifiers of organizations (PRD 6.5). Representatives state them.
 * ROR, ISSN and LEI belong to one organization, and only staff can give one
 * that status. A registry match alone never does.
 */
class ManageIdentifiers
{
    public function __construct(
        private readonly RorDirectory $ror,
        private readonly FollowRorChanges $rorChanges,
        private readonly Audit $audit,
    ) {}

    public function add(Organization $organization, User $user, string $type, string $input): LinkedIdentifier
    {
        $types = IdentifierTypes::organization($organization->type->code);
        $label = $types->labels()[$type] ?? throw ValidationException::withMessages(['type' => 'This organization cannot have this type of identifier.']);
        $value = $types->normalise($type, $input) ?? $this->fail("This does not look like a valid {$label}. Please check it for typing mistakes.");
        $key = $types->exclusiveKey($type, $value);

        $own = $organization->identifiers()->get();
        if ($own->contains(fn (LinkedIdentifier $i) => $i->value === $value && ($i->type === $type || $types->exclusiveKey($i->type, $value) === $key && $key !== null))) {
            $this->fail('This identifier is already on the list.');
        }
        if ($types->isSingle($type) && $own->contains('type', $type)) {
            $this->fail("There can be only one {$label}. Remove the one on the list first.");
        }
        if ($type === 'ror' && $this->ror->find($value)?->status !== 'active') {
            $this->fail('We could not find an active ROR record with this ID. New ROR records reach us about once a month.');
        }

        $identifier = LinkedIdentifier::query()->create([
            'organization_id' => $organization->id, 'type' => $type, 'value' => $value, 'source' => 'member',
            // The representative is not told that someone else holds it, or who.
            'status' => $key !== null && $this->holder($key) !== null ? 'disputed' : 'self_reported',
        ]);
        $this->audit->record('organization.identifier_added', $organization, ['type' => $type, 'value' => $value], $user->id);

        // On a registration, staff see it with the request. They check it once the page exists.
        if ($key !== null && $organization->status !== OrganizationStatus::Pending) {
            $staff = User::permission('organizations.manage')->get()->merge(User::role('super_admin')->get())->unique('id');
            Notification::send($staff, new PlatformNotice('data_import', 'An identifier needs a staff check', ["{$organization->official_name} added: {$label}."], 'Review identifiers', route('admin.identifiers.index')));
        }

        return $identifier;
    }

    public function remove(Organization $organization, User $user, LinkedIdentifier $identifier): void
    {
        if ($identifier->type === 'ror' && $identifier->exclusive_key !== null) {
            $this->fail('This ROR ID keeps the page up to date. Please contact us to change it.');
        }

        $identifier->delete();
        $this->audit->record('organization.identifier_removed', $organization, ['type' => $identifier->type, 'value' => $identifier->value, 'status' => $identifier->status], $user->id);
    }

    /** @param bool $move take it away from the organization that holds it now */
    public function approve(LinkedIdentifier $identifier, User $staff, bool $move = false): void
    {
        try {
            [$organization, $previous] = DB::transaction(function () use ($identifier, $staff, $move): array {
                [$locked, $organization] = $this->open($identifier, $staff);
                $key = (string) IdentifierTypes::organization()->exclusiveKey($locked->type, $locked->value);

                $holder = $this->holder($key);
                $previous = $holder ? Organization::withTrashed()->find($holder->organization_id) : null;
                if ($holder !== null) {
                    $this->takeFrom($holder, $previous, $staff, $move);
                }

                $locked->update(['status' => 'staff_reviewed', 'exclusive_key' => $key, 'verified_at' => now(), 'verified_by' => $staff->id, 'review_note' => null]);

                // Others who stated the same one now compete with a holder.
                LinkedIdentifier::query()->forReview()->whereKeyNot($locked->id)->where('value', $locked->value)
                    ->get()->each(fn (LinkedIdentifier $other) => $other->update(['status' => 'disputed']));
                $this->audit->record('organization.identifier_approved', $organization, ['type' => $locked->type, 'value' => $locked->value, 'taken_from' => $previous?->ulid], $staff->id, 'admin');

                return [$organization, $previous];
            });
        } catch (UniqueConstraintViolationException) {
            $this->fail('Another organization was given this identifier at the same moment. Please reload the page.');
        }

        $label = $this->label($identifier);
        $this->rorChanges->notifyRepresentatives($organization, 'Identifier checked: '.$label, "Our staff confirmed that this {$label} belongs to {$organization->official_name}: {$identifier->value}");
        if ($previous !== null) {
            $this->rorChanges->notifyRepresentatives($previous, 'Identifier removed: '.$label, "Our staff found that this {$label} does not belong to {$previous->official_name}: {$identifier->value}. Contact us if this is wrong.");
        }

        if ($identifier->type === 'ror' && ($record = $this->ror->find($identifier->value)) !== null) {
            $this->rorChanges->bringUpToDate($organization, $record);
        }
    }

    public function reject(LinkedIdentifier $identifier, User $staff, string $reason): void
    {
        $organization = DB::transaction(function () use ($identifier, $staff, $reason): Organization {
            [$locked, $organization] = $this->open($identifier, $staff);
            $locked->update(['status' => 'rejected', 'review_note' => $reason]);
            $this->audit->record('organization.identifier_rejected', $organization, ['type' => $locked->type, 'value' => $locked->value, 'reason' => $reason], $staff->id, 'admin');

            return $organization;
        });

        $label = $this->label($identifier);
        $this->rorChanges->notifyRepresentatives($organization, 'Identifier not accepted: '.$label, "We could not confirm this {$label} for {$organization->official_name}: {$identifier->value}. Reason: {$reason}");
    }

    public function holder(string $key): ?LinkedIdentifier
    {
        return LinkedIdentifier::query()->where('exclusive_key', $key)->first();
    }

    private function takeFrom(LinkedIdentifier $holder, ?Organization $previous, User $staff, bool $move): void
    {
        if (! $move) {
            $this->fail('Another organization holds this identifier. Choose to move it, or decline this one.');
        }
        if ($previous !== null) {
            $this->assertNoInterest($previous, $staff);
        }
        // Members are linked to that page, and the monthly ROR update relies on the ID.
        if ($holder->type === 'ror') {
            $this->fail('Another organization page already uses this ROR ID. If both describe the same organization, merge them.');
        }

        $holder->update(['status' => 'rejected', 'exclusive_key' => null, 'verified_at' => null, 'verified_by' => null, 'review_note' => 'Our staff found that it belongs to another organization.']);
    }

    /** @return array{0: LinkedIdentifier, 1: Organization} */
    private function open(LinkedIdentifier $identifier, User $staff): array
    {
        $locked = LinkedIdentifier::query()->forReview()->whereKey($identifier->id)->lockForUpdate()->first()
            ?? $this->fail('This identifier was already handled.');
        $organization = Organization::query()->reviewed()->find($locked->organization_id)
            ?? $this->fail('Decide on the registration of this organization first.');
        $this->assertNoInterest($organization, $staff);

        return [$locked, $organization];
    }

    private function assertNoInterest(Organization $organization, User $staff): void
    {
        if ($organization->roleOf($staff) !== null) {
            $this->fail('You represent one of these organizations, so another member of staff must decide.');
        }
    }

    private function label(LinkedIdentifier $identifier): string
    {
        return IdentifierTypes::organization()->labels()[$identifier->type];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['value' => $message]);
    }
}
