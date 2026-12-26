<?php

namespace Modules\Organizations\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Organizations\Enums\OrganizationStatus;
use Modules\Organizations\Events\OrganizationClaimSubmitted;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Platform\Services\Audit;
use Modules\Platform\Services\Slugs;

/**
 * A member proposes a new organization profile. It stays private (pending)
 * until staff approve the claim; the proposer gains no control before that.
 */
class ProposeOrganization
{
    public function __construct(private readonly Slugs $slugs, private readonly Audit $audit, private readonly ManageIdentifiers $identifiers) {}

    /**
     * @param  array<string, mixed>  $data  validated OrganizationRequest data + claim fields
     */
    public function handle(User $proposer, array $data): OrganizationClaim
    {
        $claim = DB::transaction(function () use ($proposer, $data) {
            $organization = Organization::query()->create([
                ...collect($data)->only([
                    'official_name', 'short_name', 'organization_type_id', 'description', 'country_code',
                    'region', 'city', 'website_url', 'public_email', 'address', 'established_year',
                ])->all(),
                'slug' => $this->slugs->unique($data['official_name'], fn (string $slug) => Organization::withTrashed()->where('slug', $slug)->exists(), 80),
                'status' => OrganizationStatus::Pending,
                'verification_status' => 'unverified',
                'created_via' => 'registration',
                'created_by' => $proposer->id,
            ]);

            $claim = OrganizationClaim::query()->create([
                'organization_id' => $organization->id,
                'claimant_user_id' => $proposer->id,
                'kind' => 'new',
                'claimant_position' => $data['claimant_position'],
                'claimant_work_email' => $data['claimant_work_email'] ?? null,
                'statement' => $data['statement'] ?? null,
                'status' => 'submitted',
            ]);

            foreach (array_filter($data['identifiers'] ?? []) as $type => $value) {
                $this->identifiers->add($organization, $proposer, $type, $value);
            }

            $this->audit->record('organization.proposed', $organization, ['claim' => $claim->ulid], $proposer->id);

            return $claim;
        });

        OrganizationClaimSubmitted::dispatch($claim);

        return $claim;
    }
}
