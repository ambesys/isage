<?php

namespace Modules\Verification\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;

class VerificationNotifier
{
    /** @param array<int, string> $lines */
    public function toRequester(VerificationRequest $request, string $title, array $lines, string $type = 'verification_update'): void
    {
        $user = User::query()->find($request->requester_user_id);
        if (! $user || $user->status->value === 'anonymized') {
            return;
        }

        $type = $request->isOrganization() && $type === 'verification_update' ? 'organization_update' : $type;
        $user->notify(new PlatformNotice($type, $title, $lines, 'View request', route('app.verification.show', $request)));
    }

    /**
     * Tells the organization in an affiliation claim about a dispute or its result.
     *
     * @param  array<int, string>  $lines
     */
    public function toRepresentatives(VerificationClaim $claim, string $title, array $lines): void
    {
        $organization = $claim->claimable instanceof OrganizationAffiliation
            ? Organization::query()->find($claim->claimable->getAttribute('organization_id')) : null;

        if ($organization) {
            $reps = $this->deciders($organization)->where('id', '!=', $claim->request->requester_user_id);
            Notification::send($reps, new PlatformNotice('affiliation_confirmation', $title, $lines, 'Open confirmations', url('/app/org/'.$organization->ulid.'/affiliations')));
        }
    }

    /** @return Collection<int, User> */
    private function deciders(Organization $organization): Collection
    {
        return User::query()->whereIn('id', $organization->representatives()
            ->whereIn('role', [OrgRole::Owner->value, OrgRole::Admin->value])->pluck('user_id'))->get();
    }

    public function confirmationRequested(Organization $organization, VerificationClaim $claim, string $memberName): void
    {
        Notification::send($this->deciders($organization), new PlatformNotice(
            'affiliation_confirmation',
            'A member asks you to confirm an affiliation',
            [$memberName.' lists an affiliation with '.$organization->official_name.': '.$claim->claim_summary.'.', 'Please confirm only if your organization’s records show it. The member sees either your name or only your role, as you choose.'],
            'Review request',
            url('/app/org/'.$organization->ulid.'/affiliations'),
        ));
    }
}
