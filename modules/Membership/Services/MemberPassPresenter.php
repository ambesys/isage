<?php

namespace Modules\Membership\Services;

use Modules\Membership\Models\Membership;
use Modules\Shared\Contracts\MemberCardDetails;
use Modules\Shared\Contracts\MemberPass;

/** Shown to the member only, on Home and on the membership page. */
class MemberPassPresenter implements MemberPass
{
    public function __construct(private readonly MemberCardDetails $details) {}

    public function for(int $userId): ?array
    {
        $membership = Membership::query()->with(['type', 'currentCertificate', 'user'])->firstWhere('user_id', $userId);
        if (! $membership) {
            return null;
        }

        return [
            'name' => $membership->user?->name,
            'photo_url' => $this->details->photoUrl($userId),
            'public_id' => $membership->displayId(),
            'status' => $membership->status->value,
            'status_label' => $membership->status->publicLabel(),
            'category' => $membership->type->name,
            'member_since' => $membership->activated_at?->toFormattedDateString(),
            'verify_url' => $membership->public_id ? CertificateRenderer::verifyUrl($membership->public_id) : null,
            'certificate_ulid' => $membership->currentCertificate?->ulid,
            'has_card' => MembershipCard::available($membership),
            'seal_url' => settings()->assetUrl('certificate_seal'),
        ];
    }
}
