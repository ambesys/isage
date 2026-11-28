<?php

namespace Modules\Organizations\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Organizations\Actions\ProposeOrganization;
use Modules\Organizations\Http\Requests\OrganizationRequest;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Organizations\Models\OrganizationType;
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
                    'submitted_at' => $c->created_at->toDateString(),
                ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('App/Organizations/Propose', [
            'types' => OrganizationType::query()->orderBy('sort_order')->get(['id', 'name']),
            'countries' => Countries::getNames(),
        ]);
    }

    public function store(OrganizationRequest $request, ProposeOrganization $propose): RedirectResponse
    {
        $user = $request->user();

        $open = OrganizationClaim::query()->where('claimant_user_id', $user->id)->where('status', 'submitted')->count();
        abort_if($open >= 3, 429, 'You already have three organization requests awaiting review.');

        $propose->handle($user, $request->validated());

        return redirect()->route('app.organizations.index')
            ->with('success', 'Thank you. Your request has been submitted for review. The organization profile will become public once it is approved.');
    }
}
