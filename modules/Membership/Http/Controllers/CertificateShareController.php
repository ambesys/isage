<?php

namespace Modules\Membership\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Modules\Membership\Enums\CertificateStatus;
use Modules\Membership\Models\MembershipCertificate;
use Modules\Membership\Services\MembershipPresenter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Signed 7-day link a member can send to others. Stops working once the certificate is replaced or revoked. */
class CertificateShareController
{
    public function __invoke(MembershipCertificate $certificate): StreamedResponse
    {
        abort_unless($certificate->status === CertificateStatus::Valid && $certificate->pdf_path, 404);

        return Storage::disk('private_documents')->response($certificate->pdf_path, MembershipPresenter::downloadName($certificate), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
