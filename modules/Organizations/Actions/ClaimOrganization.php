<?php

namespace Modules\Organizations\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Organizations\Events\OrganizationClaimSubmitted;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Platform\Services\Audit;

/**
 * A member asks to manage a page that already exists and has no owner
 * (PRD 11.4). The page stays as it is, and the member gets no control,
 * until staff approve the request.
 */
class ClaimOrganization
{
    public function __construct(private readonly Audit $audit) {}

    /** @param array<string, mixed> $data validated authority fields */
    public function handle(User $claimant, Organization $organization, array $data): OrganizationClaim
    {
        $claim = DB::transaction(function () use ($claimant, $organization, $data): OrganizationClaim {
            $locked = Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPublic()) {
                $this->fail('This page cannot be claimed.');
            }
            if ($locked->hasOwner()) {
                $this->fail('Someone already manages this page. Ask them to invite you, or contact us if you think this is wrong.');
            }
            if ($locked->claims()->where('claimant_user_id', $claimant->id)->where('status', 'submitted')->exists()) {
                $this->fail('You have already asked to manage this page. Our staff will answer that request.');
            }

            $claim = OrganizationClaim::query()->create([
                'organization_id' => $locked->id,
                'claimant_user_id' => $claimant->id,
                'kind' => 'existing',
                'claimant_position' => $data['claimant_position'],
                'claimant_work_email' => $data['claimant_work_email'] ?? null,
                'statement' => $data['statement'] ?? null,
                'status' => 'submitted',
            ]);
            $this->audit->record('organization.claim_submitted', $locked, ['claim' => $claim->ulid], $claimant->id);

            return $claim;
        });

        OrganizationClaimSubmitted::dispatch($claim);

        return $claim;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['organization' => $message]);
    }
}
