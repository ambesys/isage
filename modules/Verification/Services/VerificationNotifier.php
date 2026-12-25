<?php

namespace Modules\Verification\Services;

use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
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
        $user->notify(new PlatformNotice($type, $title, $lines, 'View request', url('/app/verification/'.$request->ulid)));
    }

    public function confirmationRequested(Organization $organization, VerificationClaim $claim, string $memberName): void
    {
        $reps = User::query()->whereIn('id', $organization->representatives()
            ->whereIn('role', [OrgRole::Owner->value, OrgRole::Admin->value])->pluck('user_id'))->get();

        Notification::send($reps, new PlatformNotice(
            'affiliation_confirmation',
            'A member asks you to confirm an affiliation',
            [$memberName.' lists an affiliation with '.$organization->official_name.': '.$claim->claim_summary.'.', 'Please confirm only if your organization’s records show it.'],
            'Review request',
            url('/app/org/'.$organization->ulid.'/affiliations'),
        ));
    }
}
