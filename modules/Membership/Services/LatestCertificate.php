<?php

namespace Modules\Membership\Services;

use Modules\Membership\Enums\CertificateStatus;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Jobs\GenerateCertificate;
use Modules\Membership\Models\CertificateTemplate;
use Modules\Membership\Models\MembershipCertificate;
use Throwable;

/**
 * Whoever opens a certificate gets the current name, design, logo and colours.
 * If something printed on it has changed, a new PDF is made first; the ID,
 * issue date and QR code stay the same.
 */
class LatestCertificate
{
    public function __construct(private readonly CertificateRenderer $renderer) {}

    public function open(MembershipCertificate $certificate): MembershipCertificate
    {
        if ($this->isCurrent($certificate)) {
            return $certificate;
        }

        try {
            GenerateCertificate::dispatchSync($certificate->membership_id, GenerateCertificate::OPENED);
        } catch (Throwable $e) {
            report($e); // The previous PDF is still valid, so serve that one.
        }

        return $certificate->refresh();
    }

    public function isCurrent(MembershipCertificate $certificate): bool
    {
        $membership = $certificate->membership;
        // Only valid certificates of active members are ever made again.
        if ($certificate->status !== CertificateStatus::Valid || $membership->status !== MembershipStatus::Active) {
            return true;
        }

        $name = CertificateName::forMembership($membership);
        $template = CertificateTemplate::activeFor($membership->holder_type);
        if ($name === null || ! $template) {
            return true;
        }

        return $certificate->pdf_path !== null
            && $certificate->design_hash === $this->renderer->designHash($membership, $template, $certificate->printed($name));
    }
}
