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
    public function __construct(private readonly MemberCardDetails $details, private readonly SharePrompts $prompts) {}

    public function for(int $userId): ?array
    {
        $membership = Membership::query()->with(['type', 'currentCertificate', 'user'])->firstWhere('user_id', $userId);
        if (! $membership) {
            return null;
        }

        $profile = $this->details->profile($userId);

        return [
            'name' => CertificateName::onPages($membership),
            'profile' => $profile,
            'public_id' => $membership->displayId(),
            'status' => $membership->status->value,
            'status_label' => $membership->status->publicLabel(),
            'category' => $membership->type->name,
            'member_since' => $membership->activated_at?->toFormattedDateString(),
            'verify_url' => $membership->public_id ? CertificateRenderer::verifyUrl($membership->public_id) : null,
            'certificate_ulid' => $membership->currentCertificate?->ulid,
            'linkedin' => $membership->status === MembershipStatus::Active && $membership->currentCertificate ? [...$this->linkedIn($membership->currentCertificate), 'post' => $this->post($membership->currentCertificate, $profile), 'post_open' => $this->prompts->open($membership, SharePrompts::POST), 'prompt' => $this->prompts->due($membership)] : null,
            'has_card' => MembershipCard::available($membership),
            'seal_url' => settings()->assetUrl('certificate_seal'),
        ];
    }

    /**
     * A ready-made post that the member can change. It says what membership is and nothing about qualifications.
     * LinkedIn and Facebook take only the address from other sites, so there the member pastes the text.
     *
     * @param  array<string, mixed>|null  $profile
     * @return array{url: string, text: string, short: string}
     */
    private function post(MembershipCertificate $certificate, ?array $profile): array
    {
        $public = ($profile['visibility'] ?? null) === 'public';
        $url = $public ? (string) $profile['url'] : CertificateRenderer::verifyUrl($certificate->public_id);
        $joined = 'I have joined '.implode(', ', array_filter([brand('name'), brand('tagline')])).'.';

        return [
            'url' => $url,
            'text' => implode("\n\n", array_filter([
                $joined,
                'It is a free network for researchers, teachers and students, with an academic profile and a membership that anyone can check.',
                ($public ? 'My profile: ' : 'Check my membership: ').$url,
                settings('registration.open') ? 'Join free: '.url('/join') : null,
            ])),
            'short' => "{$joined}\n\n{$url}", // for X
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
