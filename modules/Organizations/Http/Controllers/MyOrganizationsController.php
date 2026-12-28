<?php

namespace Modules\Organizations\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Models\User;
use Modules\Integrations\Journals\JournalList;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Organizations\Actions\ClaimOrganization;
use Modules\Organizations\Actions\ProposeOrganization;
use Modules\Organizations\Http\Requests\ClaimOrganizationRequest;
use Modules\Organizations\Http\Requests\OrganizationRequest;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Organizations\Models\OrganizationType;
use Modules\Organizations\Ror\OrganizationFromRor;
use Symfony\Component\Intl\Countries;

class MyOrganizationsController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('App/Organizations/Index', [
            'represented' => OrganizationMember::query()->with('organization.type')->where('user_id', $user->id)->get()
                ->map(fn (OrganizationMember $m) => [
                    'ulid' => $m->organization->ulid,
                    'name' => $m->organization->official_name,
                    'type' => $m->organization->type->name,
                    'role' => $m->role,
                    'slug' => $m->organization->slug,
                ]),
            'claims' => OrganizationClaim::query()->with('organization')->where('claimant_user_id', $user->id)->latest()->get()
                ->map(fn (OrganizationClaim $c) => [
                    'ulid' => $c->ulid,
                    'organization' => $c->organization->official_name,
                    'status' => $c->status,
                    'reason' => $c->status === 'rejected' ? $c->decision_reason : null,
                    'submitted_at' => $c->created_at->toFormattedDateString(),
                ]),
        ]);
    }

    /** "?issn=" fills in a journal from our copy of Crossref's list. */
    public function create(Request $request, JournalList $journals): Response
    {
        $issn = $request->query('issn');
        $issn = is_string($issn) ? IdentifierTypes::organization()->normalise('issn_print', $issn) : null;

        return Inertia::render('App/Organizations/Propose', [
            'types' => OrganizationType::query()->orderBy('sort_order')->get(['id', 'name', 'code']),
            'countries' => Countries::getNames(),
            'journal' => $issn !== null ? $journals->find($issn) : null,
        ]);
    }

    public function store(OrganizationRequest $request, ProposeOrganization $propose): RedirectResponse
    {
        $this->limitOpenRequests($request->user());
        $propose->handle($request->user(), $request->validated());

        return redirect()->route('app.organizations.index')
            ->with('success', 'Thank you. Your request has been submitted for review. The organization profile will become public once it is approved.');
    }

    /** The form to ask for a page that already exists, or that ROR knows. */
    public function claim(Request $request, RorDirectory $ror): Response
    {
        $ulid = $request->query('organization');
        $organization = is_string($ulid) ? Organization::query()->public()->with('type')->where('ulid', $ulid)->first() : null;

        // From the directory: an institution that has no page here yet. Sending the form makes one.
        $rorId = $request->query('ror');
        $rorId = is_string($rorId) ? IdentifierTypes::organization()->normalise('ror', $rorId) : null;
        $record = $organization === null && $rorId !== null ? $ror->find($rorId) : null;
        if ($record !== null && ($holder = LinkedIdentifier::holderOf('ror', $record->ror_id)) !== null) {
            $organization = Organization::query()->public()->with('type')->find($holder->organization_id);
            $record = null;
        }
        if ($record !== null && ($record->status !== 'active' || $record->country_code === null)) {
            $record = null;
        }

        return Inertia::render('App/Organizations/Claim', [
            'organization' => $organization ? [
                'ulid' => $organization->ulid,
                'ror_id' => null,
                'name' => $organization->official_name,
                'type' => $organization->type->name,
                'place' => implode(', ', array_filter([$organization->city, $organization->countryName()])),
            ] : ($record ? [
                'ulid' => null,
                'ror_id' => $record->ror_id,
                'name' => $record->name,
                'type' => 'Listed in ROR',
                'place' => implode(', ', array_filter([$record->city, Countries::exists($record->country_code) ? Countries::getName($record->country_code) : $record->country_code])),
            ] : null),
        ]);
    }

    public function storeClaim(ClaimOrganizationRequest $request, ClaimOrganization $claim, OrganizationFromRor $fromRor): RedirectResponse
    {
        $this->limitOpenRequests($request->user());
        $data = $request->validated();

        $organization = ! empty($data['organization']['ulid'])
            ? Organization::query()->public()->where('ulid', $data['organization']['ulid'])->first()
            : $fromRor->handle((string) $data['organization']['ror_id']);
        if ($organization === null) {
            throw ValidationException::withMessages(['organization' => 'We could not find this organization. Please choose it from the list again.']);
        }

        $claim->handle($request->user(), $organization, $data);

        return redirect()->route('app.organizations.index')
            ->with('success', "Thank you. Our staff will review your request to manage {$organization->official_name}.");
    }

    private function limitOpenRequests(User $user): void
    {
        $open = OrganizationClaim::query()->where('claimant_user_id', $user->id)->where('status', 'submitted')->count();
        abort_if($open >= 3, 429, 'You already have three organization requests awaiting review.');
    }
}
