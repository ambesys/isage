<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\Membership;
use Modules\Organizations\Actions\MergeOrganizations;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfessionalExperience;
use Modules\Profiles\Models\Project;
use Modules\Profiles\Models\SupervisedThesis;

/** Staff compare two pages of one institution, then merge them. */
class MergeOrganizationsController
{
    public function show(Request $request, Organization $organization, MergeOrganizations $merge): Response
    {
        $into = is_string($request->query('into')) ? Organization::query()->public()->where('ulid', $request->query('into'))->first() : null;

        return Inertia::render('Admin/Organizations/Merge', [
            'duplicate' => $this->describe($organization),
            'keep' => $into ? $this->describe($into) : null,
            'obstacle' => $into ? $merge->obstacle($into, $organization, $request->user()) : null,
            'swappable' => $into !== null && $organization->isPublic(),
        ]);
    }

    public function store(Request $request, Organization $organization, MergeOrganizations $merge): RedirectResponse
    {
        $data = $request->validate(['into' => ['required', 'string', 'size:26'], 'confirmed' => ['accepted']], ['confirmed.accepted' => 'Please confirm that both pages describe the same organization.']);
        $kept = Organization::query()->public()->where('ulid', $data['into'])->firstOrFail();
        $merge->handle($kept, $organization, $request->user());

        return redirect()->route('admin.organizations.index')->with('success', "The two pages are now one: {$kept->official_name}.");
    }

    /** @return array<string, mixed> */
    private function describe(Organization $o): array
    {
        $membership = Membership::query()->where('organization_id', $o->id)->where('status', '!=', MembershipStatus::Closed)->first();

        return [
            'ulid' => $o->ulid,
            'name' => $o->official_name,
            'type' => $o->type->name,
            'place' => implode(', ', array_filter([$o->city, $o->countryName()])),
            'website' => $o->website_url,
            'status' => $o->status->value,
            'page' => $o->isPublic() ? ($o->isClaimed() ? 'Claimed' : 'Unclaimed') : 'Awaiting review',
            'public_url' => $o->isPublic() ? route('organizations.show', $o->slug) : null,
            'ror' => $o->rorId()->value('value'),
            'public_id' => $membership?->displayId(),
            'representatives' => $o->representatives()->count(),
            'open_requests' => $o->claims()->where('status', 'submitted')->count(),
            'profile_entries' => OrganizationAffiliation::query()->where('organization_id', $o->id)->count()
                + ProfessionalExperience::query()->where('organization_id', $o->id)->count()
                + AcademicQualification::query()->where('institution_id', $o->id)->count()
                + Project::query()->where('organization_id', $o->id)->count()
                + SupervisedThesis::query()->where('institution_id', $o->id)->count(),
        ];
    }
}
