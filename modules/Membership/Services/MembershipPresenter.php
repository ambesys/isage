<?php

namespace Modules\Membership\Services;

use Illuminate\Support\Facades\RateLimiter;
use Modules\Membership\Models\CertificateTemplate;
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
        $template = CertificateTemplate::activeFor($membership->holder_type);
        $allowed = (int) settings('membership.certificate_regenerations_per_30_days');

        return [
            'ulid' => $membership->ulid,
            'number' => $membership->membership_number,
            'status' => $membership->status->value,
            'public_status' => $membership->status->publicLabel(),
            'category' => $membership->type->name,
            'code' => $membership->type->code,
            'activated_at' => $membership->activated_at?->toFormattedDateString(),
            'public_name_on_verify' => $membership->public_name_on_verify,
            'certificate_name_latin' => $membership->certificate_name_latin,
            'needs_printable_name' => $membership->membership_number !== null && CertificateName::forMembership($membership) === null,
            'verify_url' => $membership->membership_number ? CertificateRenderer::verifyUrl($membership->membership_number) : null,
            'regenerations_left' => max(0, $allowed - RateLimiter::attempts(self::regenerateKey($membership))),
            'certificate' => $certificate ? [
                'ulid' => $certificate->ulid,
                'issued_at' => $certificate->issued_at->toFormattedDateString(),
                'name' => $certificate->name_on_certificate,
                'ready' => $certificate->pdf_path !== null,
                'outdated' => $template && ($template->id !== $certificate->certificate_template_id || $template->version > $certificate->template_version),
            ] : null,
            'history' => $membership->history->map(fn ($h) => [
                'to' => $h->to_status, 'reason' => str_replace('_', ' ', $h->reason_code), 'at' => $h->created_at->toFormattedDateString(),
            ])->all(),
        ];
    }

    public static function downloadName(MembershipCertificate $certificate): string
    {
        return 'membership-certificate-'.preg_replace('/[^A-Za-z0-9-]/', '-', (string) $certificate->membership->membership_number).'.pdf';
    }
}
