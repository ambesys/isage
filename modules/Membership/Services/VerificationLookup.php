<?php

namespace Modules\Membership\Services;

use Illuminate\Http\Request;
use Modules\Membership\Enums\CertificateStatus;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\CertificateVerification;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\MembershipCertificate;

/**
 * Public membership verification with the D4 privacy rules:
 * an individual's name is shown only if they allow it, or if the visitor
 * arrived through the QR code of one of this membership's certificates.
 * The same payload feeds the HTML page and the JSON endpoint.
 */
class VerificationLookup
{
    public static function normalise(string $number): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/', '', $number) ?? ''));
    }

    /** @return array<string, mixed> */
    public function lookup(string $number, ?string $certificateUlid, string $via, Request $request): array
    {
        $number = self::normalise($number);
        $membership = strlen($number) <= 40
            ? Membership::query()->with(['type', 'user', 'organization'])->where('membership_number', $number)->first()
            : null;

        $certificate = null;
        if ($membership && $certificateUlid && preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $certificateUlid)) {
            $certificate = MembershipCertificate::query()->where('membership_id', $membership->id)->where('ulid', strtoupper($certificateUlid))->first();
        }

        CertificateVerification::query()->create([
            'membership_id' => $membership?->id,
            'certificate_id' => $certificate?->id,
            'lookup_key_hash' => hash_hmac('sha256', $number, (string) config('app.key')),
            'via' => $via === 'api' ? 'api' : ($certificate ? 'qr' : 'manual'),
            'result' => $membership ? $membership->status->value : 'not_found',
            'ip_hash' => $request->ip() ? hash_hmac('sha256', $request->ip(), (string) config('app.key')) : null,
        ]);

        if (! $membership) {
            return ['found' => false, 'number' => $number, 'checked_at' => now()->toIso8601String()];
        }

        [$name, $withheld] = $this->name($membership, $certificate);

        return [
            'found' => true,
            'number' => $membership->membership_number,
            'holder_type' => $membership->holder_type->value,
            'status' => $membership->status->publicLabel(),
            'status_code' => $membership->status === MembershipStatus::Active ? 'valid' : $membership->status->value,
            'category' => $membership->type->name,
            'name' => $name,
            'name_withheld' => $withheld,
            'member_since' => $membership->activated_at?->toDateString(),
            'expires_at' => $membership->expires_at?->toDateString(),
            'certificate' => $certificate ? [
                'id' => $certificate->ulid,
                'status' => $certificate->status->value,
                'issued_at' => $certificate->issued_at->toDateString(),
                'replaced' => $certificate->status === CertificateStatus::Superseded,
            ] : null,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /** @return array{0: ?string, 1: bool} */
    private function name(Membership $membership, ?MembershipCertificate $certificate): array
    {
        if ($membership->status === MembershipStatus::Closed) {
            return [null, true];
        }

        // Organization names are public information.
        if (! $membership->isIndividual()) {
            return [$membership->holderName(), false];
        }

        if ($certificate) {
            return [$certificate->name_on_certificate, false];
        }

        return $membership->public_name_on_verify ? [$membership->holderName(), false] : [null, true];
    }
}
