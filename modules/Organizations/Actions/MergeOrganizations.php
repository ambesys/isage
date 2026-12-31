<?php

namespace Modules\Organizations\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Enums\OrganizationStatus;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Events\OrganizationsMerged;
use Modules\Organizations\Models\AffiliationDomain;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationDepartment;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Organizations\Ror\FollowRorChanges;
use Modules\Organizations\Services\PartnerOffers;
use Modules\Platform\Services\Audit;
use Modules\Platform\Services\Slugs;

/**
 * Staff join two pages of one institution. The kept page keeps its own
 * details. Everything that points to the duplicate moves to it, the old
 * address redirects, and the duplicate is soft-deleted. There is no undo.
 */
class MergeOrganizations
{
    public function __construct(
        private readonly RorDirectory $ror,
        private readonly FollowRorChanges $rorChanges,
        private readonly Slugs $slugs,
        private readonly Audit $audit,
    ) {}

    /** Why these two cannot be merged by this person, or null. */
    public function obstacle(Organization $kept, Organization $duplicate, User $staff): ?string
    {
        return match (true) {
            $kept->is($duplicate) => 'Choose two different pages.',
            ! $kept->isPublic() => 'The page to keep must be public.',
            ! in_array($duplicate->status, [OrganizationStatus::Active, OrganizationStatus::Pending], true) => 'Only a public page or one awaiting review can be merged into another.',
            $this->hasInterest($kept, $staff) || $this->hasInterest($duplicate, $staff) => 'You represent one of these organizations or asked to, so another member of staff must do this.',
            $this->rorDisagrees($kept, $duplicate) => 'ROR lists these as two different organizations, each with its own active record. They cannot be merged.',
            default => null,
        };
    }

    public function handle(Organization $kept, Organization $duplicate, User $staff): void
    {
        [$representatives, $gotRor] = DB::transaction(function () use ($kept, $duplicate, $staff): array {
            // Always in the same order, so two merges cannot block each other.
            Organization::query()->whereKey([$kept->id, $duplicate->id])->orderBy('id')->lockForUpdate()->get();
            $kept = Organization::query()->find($kept->id) ?? $this->fail('This page was merged or removed in the meantime.');
            $duplicate = Organization::query()->find($duplicate->id) ?? $this->fail('This page was merged or removed in the meantime.');
            if ($reason = $this->obstacle($kept, $duplicate, $staff)) {
                $this->fail($reason);
            }

            $wasClaimed = $duplicate->isPublic() && $duplicate->isClaimed();
            // A page awaiting review is private, so nobody is told about it.
            $representatives = $duplicate->isPublic()
                ? OrganizationMember::query()->whereIn('organization_id', [$kept->id, $duplicate->id])->pluck('user_id')->unique()->all()
                : [];
            $rorBefore = $kept->rorId()->value('value');

            $moved = [
                'representatives' => $this->moveRepresentatives($kept, $duplicate),
                'claims' => $this->moveClaims($kept, $duplicate),
                'identifiers' => $this->moveIdentifiers($kept, $duplicate),
                'departments' => $this->moveDepartments($kept, $duplicate),
            ];
            $this->moveDomains($kept, $duplicate);
            app(PartnerOffers::class)->moveTo($kept, $duplicate);
            $this->moveAffiliationDomains($kept, $duplicate);
            $duplicate->invitations()->update(['organization_id' => $kept->id]);
            $duplicate->rorProposals()->where('status', 'pending')->update(['status' => 'superseded']);
            Organization::withTrashed()->where('parent_organization_id', $duplicate->id)->whereKeyNot($kept->id)->update(['parent_organization_id' => $kept->id]);
            Organization::withTrashed()->where('merged_into_id', $duplicate->id)->update(['merged_into_id' => $kept->id]);

            $event = new OrganizationsMerged($kept, $duplicate, $staff->id);
            event($event);

            if ($kept->parent_organization_id === $duplicate->id) {
                $kept->parent_organization_id = null;
            }
            if ($wasClaimed && ! $kept->isClaimed()) {
                $kept->created_via = $duplicate->created_via; // someone manages it now, without a claim on record
            }
            if ($wasClaimed && $duplicate->verification_status === 'verified' && $kept->verification_status === 'unverified') {
                $kept->forceFill(['verification_status' => 'verified', 'verified_at' => $duplicate->verified_at]);
            }
            $kept->save();

            $this->slugs->reassign($duplicate, $kept);
            $this->slugs->remember($kept, $duplicate->slug);
            $duplicate->forceFill(['merged_into_id' => $kept->id])->save();
            $duplicate->delete();

            $this->audit->record('organization.merged', $kept, ['duplicate' => $duplicate->ulid, 'duplicate_name' => $duplicate->official_name, 'moved' => $moved + $event->moved], $staff->id, 'admin');

            $rorNow = $kept->rorId()->value('value');
            if ($rorNow !== $rorBefore) {
                // Questions about the old record make no sense any more.
                $kept->rorProposals()->where('status', 'pending')->update(['status' => 'superseded']);
            }

            return [$representatives, $rorNow !== $rorBefore ? $rorNow : null];
        }, attempts: 3);

        $kept->refresh();
        Notification::send(User::query()->whereIn('id', $representatives)->get(), new PlatformNotice('organization_update', 'Two pages of '.$kept->official_name.' are now one', [
            "Our staff merged \"{$duplicate->official_name}\" into \"{$kept->official_name}\". The representatives of both pages now manage this one.",
            'If this is wrong, please contact us.',
        ], 'Open the workspace', route('app.org.show', $kept->ulid)));

        if ($gotRor !== null && ($record = $this->ror->find($gotRor)) !== null) {
            $this->rorChanges->bringUpToDate($kept, $record);
        }
    }

    private function hasInterest(Organization $organization, User $staff): bool
    {
        return $organization->roleOf($staff) !== null
            || $organization->claims()->where('claimant_user_id', $staff->id)->where('status', 'submitted')->exists();
    }

    /** Two ROR IDs mean two institutions, unless ROR has retired one of them. */
    private function rorDisagrees(Organization $kept, Organization $duplicate): bool
    {
        $a = $kept->rorId()->value('value');
        $b = $duplicate->rorId()->value('value');

        return $a !== null && $b !== null && $a !== $b && ! $this->isRetired($a) && ! $this->isRetired($b);
    }

    private function isRetired(string $rorId): bool
    {
        $record = $this->ror->find($rorId);

        return $record !== null && $record->status !== 'active';
    }

    private function moveRepresentatives(Organization $kept, Organization $duplicate): int
    {
        $existing = OrganizationMember::query()->where('organization_id', $kept->id)->get()->keyBy('user_id');
        $members = OrganizationMember::query()->where('organization_id', $duplicate->id)->get();
        foreach ($members as $member) {
            $own = $existing->get($member->user_id);
            if ($own === null) {
                $member->update(['organization_id' => $kept->id]);

                continue;
            }
            // On both pages: the higher role stays.
            if (! OrgRole::from($own->role)->atLeast(OrgRole::from($member->role))) {
                $own->update(['role' => $member->role]);
            }
            $member->delete();
        }

        return $members->count();
    }

    private function moveClaims(Organization $kept, Organization $duplicate): int
    {
        // An open request for the duplicate is now a request for a page that exists.
        $duplicate->claims()->where('status', 'submitted')->update(['kind' => 'existing']);

        return $duplicate->claims()->update(['organization_id' => $kept->id]);
    }

    private function moveIdentifiers(Organization $kept, Organization $duplicate): int
    {
        $types = IdentifierTypes::organization($kept->type->code);
        $count = 0;
        foreach (LinkedIdentifier::query()->where('organization_id', $duplicate->id)->orderBy('id')->get() as $identifier) {
            $rival = LinkedIdentifier::query()->where('organization_id', $kept->id)->where('type', $identifier->type)
                ->when(! $types->isSingle($identifier->type), fn ($q) => $q->where('value', $identifier->value))->first();

            if ($rival !== null && ! $this->replaces($identifier, $rival)) {
                $identifier->delete();

                continue;
            }
            $rival?->delete();
            $identifier->update(['organization_id' => $kept->id]);
            $count++;
        }

        return $count;
    }

    private function replaces(LinkedIdentifier $identifier, LinkedIdentifier $rival): bool
    {
        if ($identifier->exclusive_key === null) {
            return false;
        }

        // Both confirmed: only a retired ROR ID gives way.
        return $rival->exclusive_key === null
            || ($identifier->type === 'ror' && $this->isRetired($rival->value) && ! $this->isRetired($identifier->value));
    }

    private function moveDepartments(Organization $kept, Organization $duplicate): int
    {
        $existing = OrganizationDepartment::query()->where('organization_id', $kept->id)->pluck('id', 'slug');
        $departments = OrganizationDepartment::query()->where('organization_id', $duplicate->id)->get();
        foreach ($departments as $department) {
            if ($existing->has($department->slug)) {
                OrganizationDepartment::query()->where('parent_department_id', $department->id)->whereKeyNot($existing[$department->slug])->update(['parent_department_id' => $existing[$department->slug]]);
                $department->delete();
            } else {
                $department->update(['organization_id' => $kept->id]);
            }
        }

        return $departments->count();
    }

    private function moveAffiliationDomains(Organization $kept, Organization $duplicate): void
    {
        foreach (AffiliationDomain::query()->where('organization_id', $duplicate->id)->get() as $domain) {
            $own = AffiliationDomain::query()->where('organization_id', $kept->id)->where('domain', $domain->domain)->first();
            if ($own === null) {
                $domain->update(['organization_id' => $kept->id]);
            } elseif ($own->status === 'pending') {
                $own->requesters()->syncWithoutDetaching($domain->requesters()->pluck('users.id')->all());
            }
        }
    }

    private function moveDomains(Organization $kept, Organization $duplicate): void
    {
        $duplicate->domains()->update(['organization_id' => $kept->id] + ($kept->domains()->where('is_primary', true)->exists() ? ['is_primary' => false] : []));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['merge' => $message]);
    }
}
