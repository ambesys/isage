<?php

namespace Modules\Membership\Services;

use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\MembershipCertificate;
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
            'profile' => $this->details->profile($userId),
            'public_id' => $membership->displayId(),
            'status' => $membership->status->value,
            'status_label' => $membership->status->publicLabel(),
            'category' => $membership->type->name,
            'member_since' => $membership->activated_at?->toFormattedDateString(),
            'verify_url' => $membership->public_id ? CertificateRenderer::verifyUrl($membership->public_id) : null,
            'certificate_ulid' => $membership->currentCertificate?->ulid,
            'linkedin' => $membership->status === MembershipStatus::Active && $membership->currentCertificate ? $this->linkedIn($membership->currentCertificate) : null,
            'has_card' => MembershipCard::available($membership),
            'seal_url' => settings()->assetUrl('certificate_seal'),
        ];
    }

    /**
     * LinkedIn's "Add to Profile" link (addtoprofile.linkedin.com). LinkedIn may ignore the details, so the page also lists them.
     *
     * @return array{url: string, details: array<string, string>}
     */
    private function linkedIn(MembershipCertificate $certificate): array
    {
        $name = brand('name').' Membership';
        $url = CertificateRenderer::verifyUrl($certificate->public_id);
        $page = (string) settings('membership.linkedin_page_id');

        return [
            'url' => 'https://www.linkedin.com/profile/add?'.http_build_query([
                'startTask' => 'CERTIFICATION_NAME',
                'name' => $name,
                // One or the other, never both.
                ...($page !== '' ? ['organizationId' => $page] : ['organizationName' => brand('name')]),
                'issueYear' => $certificate->issued_at->year,
                'issueMonth' => $certificate->issued_at->month,
                'certUrl' => $url,
                'certId' => $certificate->displayId(),
            ], '', '&', PHP_QUERY_RFC3986),
            'details' => [
                'Name' => $name,
                'Issuing organization' => brand('name'),
                'Issue date' => $certificate->issued_at->format('F Y'),
                'Credential ID' => $certificate->displayId(),
                'Credential URL' => $url,
            ],
        ];
    }
}
