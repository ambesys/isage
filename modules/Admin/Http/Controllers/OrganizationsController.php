<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Organizations\Actions\ReviewOrganizationClaim;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;

class OrganizationsController
{
    public function index(Request $request): Response
    {
        $canSeeEmail = $request->user()->can('members.view_private_fields');

        return Inertia::render('Admin/Organizations/Index', [
            'claims' => OrganizationClaim::query()->with(['organization.type', 'claimant'])
                ->where('status', 'submitted')->oldest()->get()
                ->map(fn (OrganizationClaim $c) => [
                    'ulid' => $c->ulid,
                    'kind' => $c->kind,
                    'organization' => [
                        'name' => $c->organization->official_name,
                        'type' => $c->organization->type->name,
                        'country' => $c->organization->countryName(),
                        'city' => $c->organization->city,
                        'website' => $c->organization->website_url,
                        'description' => $c->organization->description,
                    ],
                    'claimant' => [
                        'name' => $c->claimant->name,
                        'ulid' => $c->claimant->ulid,
                        'position' => $c->claimant_position,
                        'work_email' => $canSeeEmail ? $c->claimant_work_email : ($c->claimant_work_email ? '(hidden)' : null),
                        'is_self' => $c->claimant_user_id === $request->user()->id,
                    ],
                    'statement' => $c->statement,
                    'submitted_at' => $c->created_at->toDateTimeString(),
                ]),
            'organizations' => Organization::query()->with('type')->latest('id')->paginate(25)
                ->through(fn (Organization $o) => [
                    'ulid' => $o->ulid,
                    'name' => $o->official_name,
                    'type' => $o->type->name,
                    'country' => $o->country_code,
                    'status' => $o->status->value,
                    'verification' => $o->verification_status,
                    'public_url' => $o->isPublic() ? route('organizations.show', $o->slug) : null,
                ]),
        ]);
    }

    public function approve(Request $request, OrganizationClaim $claim, ReviewOrganizationClaim $review): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $review->approve($claim, $request->user(), $data['note'] ?? null);

        return back()->with('success', 'Approved. The organization is now public and the claimant is its owner.');
    }

    public function reject(Request $request, OrganizationClaim $claim, ReviewOrganizationClaim $review): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);
        $review->reject($claim, $request->user(), $data['reason']);

        return back()->with('success', 'Claim rejected. The reason will be shown to the claimant.');
    }
}
