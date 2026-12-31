<?php

namespace Modules\Organizations\Services;

use Illuminate\Support\Facades\Gate;
use Modules\Identity\Models\User;
use Modules\Organizations\Contracts\WorkspacePart;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Organizations\Models\RorUpdateProposal;

/**
 * The frame around every page of an organization's workspace: heading and tabs.
 */
class Workspace
{
    /** @return array<string, mixed> */
    public function frame(Organization $organization, User $user): array
    {
        $organization->loadMissing('type');
        $base = '/app/org/'.$organization->ulid;
        $canUpdate = Gate::forUser($user)->allows('update', $organization);

        $tabs = [
            ['label' => 'Overview', 'href' => $base],
            // Viewers see the same details without a way to change them.
            ['label' => $canUpdate ? 'Edit page' : 'Page details', 'href' => $base.'/edit'],
        ];
        foreach ($this->parts() as $part) {
            if ($tab = $part->tab($organization, $user)) {
                $tabs[] = ['label' => $tab['label'], 'href' => $base.'/'.$tab['path'], 'waiting' => $tab['waiting']];
            }
        }
        $tabs[] = ['label' => 'Representatives', 'href' => $base.'/representatives'];
        if ($canUpdate) {
            $tabs[] = ['label' => 'ROR updates', 'href' => $base.'/ror', 'waiting' => $this->rorProposal($organization) ? 1 : 0];
        }
        if (PartnerOffers::open($organization) && Gate::forUser($user)->allows('manageRepresentatives', $organization)) {
            $tabs[] = ['label' => 'Partner offer', 'href' => $base.'/partner'];
        }
        $tabs[] = ['label' => 'Settings', 'href' => $base.'/settings'];

        return [
            'ulid' => $organization->ulid,
            'name' => $organization->official_name,
            'about' => implode(' · ', array_filter([
                $organization->type->name,
                implode(', ', array_filter([$organization->city, $organization->countryName()])),
                'your role: '.strtolower((string) $organization->roleOf($user)?->label()),
            ])),
            'status' => $organization->status->value,
            'public_url' => $organization->isPublic() ? route('organizations.show', $organization->slug) : null,
            'can_update' => $canUpdate,
            'tabs' => $tabs,
        ];
    }

    /** @return array<string, array<string, mixed>|null> */
    public function data(Organization $organization, User $user): array
    {
        $data = [];
        foreach ($this->parts() as $part) {
            $data[$part->key()] = $part->data($organization, $user);
        }

        return $data;
    }

    public function rorProposal(Organization $organization): ?RorUpdateProposal
    {
        return RorUpdateProposal::query()->pending()->where('organization_id', $organization->id)->where('audience', 'representative')->latest('id')->first();
    }

    /** @return array<int, array{ulid: string, name: string}> the other organizations this member represents */
    public function others(Organization $organization, User $user): array
    {
        return OrganizationMember::query()->with('organization')->where('user_id', $user->id)->where('organization_id', '!=', $organization->id)->get()
            ->map(fn (OrganizationMember $m) => ['ulid' => $m->organization->ulid, 'name' => $m->organization->official_name])->sortBy('name')->values()->all();
    }

    /** @return array<string, int> number of representatives by role, highest role first */
    public function roleCounts(Organization $organization): array
    {
        $counts = $organization->representatives()->pluck('role')->countBy()->all();

        return array_filter(array_map(fn (OrgRole $role) => $counts[$role->value] ?? 0, array_column(OrgRole::cases(), null, 'value')));
    }

    /** @return iterable<WorkspacePart> */
    private function parts(): iterable
    {
        return app()->tagged('organization-workspace');
    }
}
