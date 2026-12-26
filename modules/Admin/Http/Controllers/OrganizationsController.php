<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Organizations\Models\AffiliationDomain;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\RorUpdateProposal;
use Modules\Verification\Enums\RequestStatus;
use Modules\Verification\Models\VerificationRequest;

class OrganizationsController
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Organizations/Index', [
            // Claims are reviewed with their evidence in the verification queue.
            'pendingClaims' => VerificationRequest::query()->where('kind', 'organization')
                ->whereIn('status', [RequestStatus::Submitted, RequestStatus::UnderReview, RequestStatus::MoreInfoRequested])->count(),
            'rorUpdates' => RorUpdateProposal::query()->pending()->forStaff()->whereHas('organization')->count(),
            'identifiers' => LinkedIdentifier::query()->forReview()->whereIn('organization_id', Organization::query()->reviewed()->select('id'))->count(),
            'emailDomains' => AffiliationDomain::query()->where('status', 'pending')->whereHas('organization')->count(),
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
}
