<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Organizations\Events\OrganizationTypeChanged;
use Modules\Organizations\Http\Requests\OrganizationRequest;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationType;
use Modules\Organizations\Ror\FollowRorChanges;
use Modules\Platform\Services\Audit;
use Symfony\Component\Intl\Countries;

/** Staff change what identifies an organization. Its representatives cannot. */
class EditOrganizationController
{
    public function show(Organization $organization): Response
    {
        return Inertia::render('Admin/Organizations/Edit', [
            'organization' => $organization->only(['ulid', ...OrganizationRequest::IDENTITY]),
            'publicUrl' => $organization->isPublic() ? route('organizations.show', $organization->slug) : null,
            'types' => OrganizationType::query()->orderBy('sort_order')->get(['id', 'name']),
            'countries' => Countries::getNames(),
        ]);
    }

    public function update(Request $request, Organization $organization, Audit $audit, FollowRorChanges $representatives): RedirectResponse
    {
        $organization->fill($request->validate(OrganizationRequest::identityRules()));
        $changes = [];
        foreach ($organization->getDirty() as $field => $new) {
            $changes[$field] = ['from' => $organization->getOriginal($field), 'to' => $new];
        }
        if ($changes === []) {
            return back()->with('success', 'Nothing changed.');
        }

        DB::transaction(function () use ($organization, $changes, $request, $audit): void {
            $organization->save();
            $audit->record('organization.identity_changed', $organization, $changes, $request->user()->id, 'admin');
        });

        if (isset($changes['organization_type_id'])) {
            OrganizationTypeChanged::dispatch($organization->fresh());
        }
        $representatives->notifyRepresentatives($organization, 'Details updated for '.$organization->official_name, 'Our staff changed the official name, type or country of this page. If something is wrong, please contact us.');

        return redirect()->route('admin.organizations.index')->with('success', "Saved: {$organization->official_name}.");
    }
}
