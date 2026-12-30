<?php

namespace Modules\Admin\Services;

use Modules\Identity\Models\User;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\MembershipCertificate;
use Modules\Membership\Models\MembershipStatusHistory;
use Modules\Membership\Services\CertificateRenderer;

/** One membership with its certificates and history, for the member page and the organization page. */
class MembershipDetails
{
    /** @return array<string, mixed> */
    public function of(Membership $membership, User $actor): array
    {
        $membership->load(['type', 'user', 'organization', 'certificates', 'history']);

        return [
            'membership' => [
                'ulid' => $membership->ulid,
                'public_id' => $membership->displayId(),
                'holder' => $membership->holderName(),
                'holder_type' => $membership->holder_type->value,
                'holder_ulid' => $membership->user?->ulid,
                'category' => $membership->type->name.' ('.$membership->type->code.')',
                'status' => $membership->status->value,
                'allowed_next' => array_map(fn (MembershipStatus $s) => $s->value, array_values(array_filter(
                    $membership->status->allowedNext(), fn (MembershipStatus $s) => $s !== MembershipStatus::Closed,
                ))),
                'activated_at' => $membership->activated_at?->toDateTimeString(),
                'public_name_on_verify' => $membership->public_name_on_verify,
                'verify_url' => $membership->public_id ? CertificateRenderer::verifyUrl($membership->public_id) : null,
                'is_self' => $membership->user_id === $actor->id,
            ],
            'certificates' => $membership->certificates->map(fn (MembershipCertificate $c) => [
                'ulid' => $c->ulid, 'public_id' => $c->displayId(), 'status' => $c->status->value, 'issued_at' => $c->issued_at->toDateTimeString(),
                'name' => $c->name_on_certificate, 'template_version' => $c->template_version, 'revoke_reason' => $c->revoke_reason,
            ]),
            'history' => $membership->history->map(fn (MembershipStatusHistory $h) => [
                'from' => $h->from_status, 'to' => $h->to_status, 'reason_code' => $h->reason_code, 'reason' => $h->reason_text,
                'actor' => $h->actor_user_id, 'at' => $h->created_at->toDateTimeString(),
            ]),
            'can' => [
                'lifecycle' => $actor->can('memberships.manage_lifecycle'),
                'revoke_certificate' => $actor->can('memberships.revoke_certificate'),
            ],
        ];
    }
}
