<?php

namespace Modules\Verification\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Organizations\Events\OrganizationClaimSubmitted;
use Modules\Verification\Actions\SubmitClaim;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Enums\RequestStatus;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;
use Modules\Verification\Services\ClaimEvents;

/**
 * Every organization proposal becomes a verification request with two claims:
 * the organization exists, and the claimant may represent it (docs §1).
 */
class CreateOrganizationVerification
{
    public function handle(OrganizationClaimSubmitted $event): void
    {
        $orgClaim = $event->claim;
        $organization = $orgClaim->organization;

        DB::transaction(function () use ($orgClaim, $organization) {
            $request = VerificationRequest::query()->create([
                'requester_user_id' => $orgClaim->claimant_user_id, 'subject_type' => 'organization', 'subject_id' => $organization->id,
                'kind' => 'organization', 'status' => RequestStatus::Submitted, 'statement' => $orgClaim->statement,
                'submitted_at' => now(), 'sla_due_at' => now()->addDays(SubmitClaim::reviewDays()),
            ]);

            foreach ([ClaimType::OrgExistence, ClaimType::OrgRepresentativeAuthority] as $type) {
                $claim = VerificationClaim::query()->create([
                    'verification_request_id' => $request->id, 'claim_type' => $type,
                    'claimable_type' => $organization->getMorphClass(), 'claimable_id' => $organization->id,
                    'claim_summary' => $type === ClaimType::OrgExistence
                        ? $organization->official_name
                        : $orgClaim->claimant_position.' at '.$organization->official_name,
                    'status' => ClaimStatus::Pending, 'level' => $type->level(), 'method' => 'staff_review',
                ]);
                ClaimEvents::record($claim, 'submitted', $orgClaim->claimant_user_id);

                if ($type === ClaimType::OrgExistence && $orgClaim->kind === 'existing' && ($ror = $organization->rorId()->value('value'))) {
                    $claim->evidence()->create(['evidence_type' => 'official_url', 'note' => 'This page already exists here and is linked to '.$ror.'.']);
                }

                if ($type === ClaimType::OrgRepresentativeAuthority && $this->workEmailMatchesWebsite($orgClaim->claimant_work_email, $organization->website_url)) {
                    $claim->evidence()->create([
                        'evidence_type' => 'official_url',
                        'note' => 'The work e-mail given has the same domain as the website (not yet confirmed with a code).',
                    ]);
                }
            }

            $orgClaim->forceFill(['verification_request_id' => $request->id])->save();
        });
    }

    private function workEmailMatchesWebsite(?string $email, ?string $website): bool
    {
        $host = $website ? parse_url($website, PHP_URL_HOST) : null;
        if (! $email || ! is_string($host) || ! str_contains($email, '@')) {
            return false;
        }

        $site = (string) preg_replace('/^www\./', '', strtolower($host));
        $domain = strtolower(substr($email, strrpos($email, '@') + 1));

        return $domain === $site || str_ends_with($domain, '.'.$site);
    }
}
