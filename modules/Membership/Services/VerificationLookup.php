<?php

namespace Modules\Membership\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Membership\Enums\CertificateStatus;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\CertificateVerification;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\MembershipCertificate;
use Modules\Shared\Enums\PublicIdKind;
use Modules\Shared\Support\PublicId;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Public verification with the D4 privacy rules:
 * - a person's ID shows the name only if they allow it, and never reveals
 *   that the person holds a credential or its ID;
 * - a credential ID shows the name printed on it;
 * - a replaced credential shows nothing except that it was replaced.
 * The same payload feeds the HTML page and the JSON endpoint.
 */
class VerificationLookup
{
    /**
     * Site-wide cap on well-formed person and organization IDs that match
     * nothing: honest typos fail the check character, so these are guesses.
     * Credential IDs are too long to guess and are never capped, so nobody can
     * use the cap to stop certificates from being verified.
     */
    public const FAILED_LOOKUPS_PER_HOUR = 1000;

    private const FAILED_LOOKUPS_KEY = 'verify-failed-lookups';

    /** @return array<string, mixed> */
    public function lookup(string $input, string $via, Request $request): array
    {
        $id = PublicId::normalise($input);
        $kind = PublicId::kindOf($id);
        $guessable = $kind !== null && $kind !== PublicIdKind::Credential;

        // Applies to known IDs too: answering only those would confirm a guess.
        if ($guessable && RateLimiter::tooManyAttempts(self::FAILED_LOOKUPS_KEY, self::FAILED_LOOKUPS_PER_HOUR)) {
            throw new TooManyRequestsHttpException(RateLimiter::availableIn(self::FAILED_LOOKUPS_KEY), 'Too many lookups. Please try again later.');
        }

        $certificate = $kind === PublicIdKind::Credential
            ? MembershipCertificate::query()->with(['membership.type', 'membership.user', 'membership.organization'])->where('public_id', $id)->first()
            : null;
        $membership = match ($kind) {
            null => null,
            PublicIdKind::Credential => $certificate?->membership,
            default => Membership::query()->with(['type', 'user', 'organization'])->where('public_id', $id)->first(),
        };

        $result = match (true) {
            $certificate !== null => $this->credential($certificate),
            $membership !== null => $this->holder($membership),
            // Anyone can compute the check character, so telling a typo from an unknown ID reveals nothing.
            default => ['found' => false, 'reason' => $kind ? 'not_found' : (PublicId::lookalike($id) ?? 'invalid')],
        };

        if ($guessable && $membership === null && RateLimiter::hit(self::FAILED_LOOKUPS_KEY, 3600) === self::FAILED_LOOKUPS_PER_HOUR) {
            Log::warning('Verification: the hourly cap on failed lookups was reached. Person and organization lookups are paused.');
        }

        CertificateVerification::query()->create([
            'membership_id' => $membership?->id,
            'certificate_id' => $certificate?->id,
            'lookup_key_hash' => hash_hmac('sha256', $id, (string) config('app.key')),
            'via' => $via,
            'result' => $result['status_code'] ?? $result['reason'],
            'ip_hash' => $request->ip() ? hash_hmac('sha256', $request->ip(), (string) config('app.key')) : null,
        ]);

        return $result + [
            'id' => $kind ? $id : trim($input),
            'id_display' => $kind ? PublicId::display($id) : trim($input),
            'kind' => $kind?->value,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function holder(Membership $membership): array
    {
        $name = match (true) {
            $membership->status === MembershipStatus::Closed => null,
            // Organization names are public information.
            ! $membership->isIndividual(), $membership->public_name_on_verify => CertificateName::onPages($membership),
            default => null,
        };

        return [
            'found' => true,
            'holder_type' => $membership->holder_type->value,
            'status' => $membership->status->publicLabel(),
            'status_code' => $this->statusCode($membership),
            'category' => $membership->type->name,
            'name' => $name,
            'name_withheld' => $name === null,
            'member_since' => $membership->activated_at?->toDateString(),
            'expires_at' => $membership->expires_at?->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    private function credential(MembershipCertificate $certificate): array
    {
        // Members replace a certificate to cancel copies they shared: no name, holder or successor.
        if ($certificate->status === CertificateStatus::Superseded) {
            return ['found' => true, 'status' => 'Replaced', 'status_code' => 'replaced'];
        }

        $membership = $certificate->membership;
        $revoked = $certificate->status === CertificateStatus::Revoked;
        $name = $membership->status === MembershipStatus::Closed ? null : CertificateName::stillTrue($certificate->name_on_certificate, $membership);

        return [
            'found' => true,
            'holder_type' => $membership->holder_type->value,
            'status' => $revoked && $membership->status !== MembershipStatus::Closed ? 'Revoked' : $membership->status->publicLabel(),
            'status_code' => $revoked && $membership->status !== MembershipStatus::Closed ? 'revoked' : $this->statusCode($membership),
            'category' => $certificate->category_on_certificate,
            'name' => $name,
            'name_withheld' => $name === null,
            'issued_at' => $certificate->issued_at->toDateString(),
            'member_id' => $membership->displayId(),
            'membership_status' => $membership->status->publicLabel(),
        ];
    }

    private function statusCode(Membership $membership): string
    {
        return $membership->status === MembershipStatus::Active ? 'valid' : $membership->status->value;
    }
}
