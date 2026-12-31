<?php

namespace Modules\Membership\Services;

use Illuminate\Support\Facades\RateLimiter;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\MembershipCertificate;

/**
 * Data for the member-area membership card (individual and organization).
 */
class MembershipPresenter
{
    public static function regenerateKey(Membership $membership): string
    {
        return 'certificate-regenerate:'.$membership->id;
    }

    /** @return array<string, mixed>|null */
    public function present(?Membership $membership): ?array
    {
        if (! $membership) {
            return null;
        }

        $membership->loadMissing(['type', 'currentCertificate', 'history']);
        $certificate = $membership->currentCertificate;
        $allowed = (int) settings('membership.certificate_regenerations_per_30_days');

        return [
            'ulid' => $membership->ulid,
            'public_id' => $membership->displayId(),
            'status' => $membership->status->value,
            'public_status' => $membership->status->publicLabel(),
            'category' => $membership->type->name,
            'code' => $membership->type->code,
            'activated_at' => $membership->activated_at?->toFormattedDateString(),
            'public_name_on_verify' => $membership->public_name_on_verify,
            'show_title' => $membership->show_title,
            'checked_title' => CertificateName::checkedTitle($membership),
            'certificate_name_latin' => $membership->certificate_name_latin,
            'needs_printable_name' => $membership->public_id !== null && CertificateName::forMembership($membership) === null,
            'has_card' => MembershipCard::available($membership),
            'verify_url' => $membership->public_id ? CertificateRenderer::verifyUrl($membership->public_id) : null,
            'regenerations_left' => max(0, $allowed - RateLimiter::attempts(self::regenerateKey($membership))),
            'certificate' => $certificate ? [
                'ulid' => $certificate->ulid,
                'public_id' => $certificate->displayId(),
                'issued_at' => $certificate->issued_at->toFormattedDateString(),
                'name' => CertificateName::forMembership($membership) ?? $certificate->name_on_certificate,
            ] : null,
            'history' => $membership->history->map(fn ($h) => [
                'to' => $h->to_status, 'reason' => str_replace('_', ' ', $h->reason_code), 'at' => $h->created_at->toFormattedDateString(),
            ])->all(),
        ];
    }

    public static function downloadName(MembershipCertificate $certificate): string
    {
        return 'membership-certificate-'.$certificate->displayId().'.pdf';
    }
}
