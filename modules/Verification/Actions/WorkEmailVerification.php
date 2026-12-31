<?php

namespace Modules\Verification\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Domains\AffiliationDomains;
use Modules\Organizations\Domains\EmailDomainRules;
use Modules\Organizations\Models\Organization;
use Modules\Platform\Services\Audit;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Enums\RequestStatus;
use Modules\Verification\Models\BlockedDomain;
use Modules\Verification\Models\EmailCode;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;
use Modules\Verification\Services\ClaimEffects;
use Modules\Verification\Services\ClaimEvents;
use Modules\Verification\Services\ClaimTargets;
use Modules\Verification\Services\VerificationNotifier;

/**
 * Auto path (docs §5.3): a 6-digit code sent to a work address on a domain that
 * is accepted for the institution (AffiliationDomains) approves an `email_domain` claim for that
 * affiliation. For organization claims the confirmed address is recorded as
 * evidence for staff, never as an automatic approval.
 * The full address is never stored; only its domain.
 */
class WorkEmailVerification
{
    public const CODE_MINUTES = 30;

    public const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly AffiliationDomains $domains,
        private readonly EmailDomainRules $rules,
        private readonly ClaimTargets $targets,
        private readonly ClaimEffects $effects,
        private readonly VerificationNotifier $notifier,
        private readonly Audit $audit,
    ) {}

    /** Null when staff must check the institution's domain first. */
    public function startForAffiliation(User $user, string $affiliationUlid, string $email): ?VerificationClaim
    {
        /** @var OrganizationAffiliation $affiliation */
        $affiliation = $this->targets->resolve(ClaimType::EmailDomain, $affiliationUlid, $user);
        $organization = Organization::query()->find($affiliation->getAttribute('organization_id'));

        if (! $organization || ! $organization->isPublic()) {
            throw ValidationException::withMessages(['target' => 'Choose the organization from the list on your profile first. A name typed by hand cannot be confirmed by e-mail.']);
        }

        $domain = $this->domainOf($email);
        if (! $this->domains->accepts($organization, $domain)) {
            if ($this->domains->ask($organization, $user, $domain)) {
                return null;
            }
            throw ValidationException::withMessages(['email' => 'We cannot match this address to '.$organization->official_name.'. Use your work address there, or upload a document instead.']);
        }

        $claim = DB::transaction(function () use ($user, $affiliation) {
            $this->targets->lock($affiliation);
            $existing = VerificationClaim::query()->where('claimable_type', $affiliation->getMorphClass())->where('claimable_id', $affiliation->getKey())
                ->where('claim_type', ClaimType::EmailDomain)->where('status', ClaimStatus::Pending)->first();
            if ($existing) {
                return $existing;
            }

            SubmitClaim::assertNoOpenOrApprovedClaim($affiliation->getMorphClass(), $affiliation->getKey(), ClaimType::EmailDomain);

            $request = VerificationRequest::query()->create([
                'requester_user_id' => $user->id, 'subject_type' => 'user', 'subject_id' => $user->id, 'kind' => 'affiliation',
                'status' => RequestStatus::Submitted, 'submitted_at' => now(),
            ]);

            return VerificationClaim::query()->create([
                'verification_request_id' => $request->id, 'claim_type' => ClaimType::EmailDomain,
                'claimable_type' => $affiliation->getMorphClass(), 'claimable_id' => $affiliation->getKey(),
                'claim_summary' => $this->targets->summary(ClaimType::EmailDomain, $affiliation),
                'status' => ClaimStatus::Pending, 'level' => ClaimType::EmailDomain->level(), 'method' => 'work_email',
            ]);
        });

        $this->sendCode($user, $claim, $email, $domain);

        return $claim;
    }

    public function startForOrganization(User $user, VerificationRequest $request, string $email): VerificationClaim
    {
        $organization = $request->subjectOrganization();
        $claim = $request->claims()->where('claim_type', ClaimType::OrgRepresentativeAuthority)->first();
        if (! $organization || ! $claim || ! $claim->status->isOpen() || $request->requester_user_id !== $user->id) {
            abort(404);
        }

        $domain = $this->domainOf($email);
        $website = $this->websiteDomain($organization);
        if (! $website || ($domain !== $website && ! str_ends_with($domain, '.'.$website))) {
            throw ValidationException::withMessages(['email' => 'The address must be on the organization’s website domain'.($website ? " ({$website})" : '').'.']);
        }

        $this->sendCode($user, $claim, $email, $domain);

        return $claim;
    }

    public function confirm(User $user, VerificationClaim $claim, string $code): void
    {
        $record = EmailCode::query()->where('claim_id', $claim->id)->where('user_id', $user->id)
            ->whereNull('confirmed_at')->latest('id')->first();

        if (! $record || $record->expires_at->isPast() || $record->attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['code' => 'This code has expired. Request a new one.']);
        }

        if (! hash_equals($record->code_hash, $this->hash(trim($code), $claim))) {
            $record->increment('attempts');
            throw ValidationException::withMessages(['code' => 'That code is not correct.']);
        }

        DB::transaction(function () use ($user, $claim, $record) {
            $record->forceFill(['confirmed_at' => now()])->save();
            $claim->evidence()->create([
                'evidence_type' => 'work_email', 'note' => 'Work e-mail address at '.$record->domain.' confirmed with a one-time code.', 'uploaded_by' => $user->id,
            ]);
            ClaimEvents::record($claim, 'work_email_confirmed', $user->id, ['domain' => $record->domain]);

            if ($claim->claim_type !== ClaimType::EmailDomain) {
                return; // organization claims: evidence for staff only
            }

            $claim->forceFill([
                'status' => ClaimStatus::Approved, 'approved_at' => now(), 'decided_at' => now(),
                'expires_at' => now()->addMonths((int) settings('verification.work_email_valid_months')),
                'scope_note' => 'Work e-mail address at '.$record->domain.' confirmed on '.now()->toFormattedDateString().'.',
            ])->save();
            ClaimEvents::record($claim, 'approved', null, ['auto' => 'work_email']);
            $claim->request->forceFill(['status' => RequestStatus::Decided])->save();
            $this->effects->approved($claim);
            $this->audit->record('verification.auto_approved', $claim, ['method' => 'work_email', 'domain' => $record->domain], $user->id);
        });

        if ($claim->fresh()?->status === ClaimStatus::Approved) {
            $this->notifier->toRequester($claim->request, 'Work e-mail confirmed', ['Your work e-mail at '.$record->domain.' is now confirmed for "'.$claim->claim_summary.'". This confirms your address, not your role. The confirmation lasts '.settings('verification.work_email_valid_months').' months.']);
        }
    }

    private function sendCode(User $user, VerificationClaim $claim, string $email, string $domain): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        EmailCode::query()->where('claim_id', $claim->id)->whereNull('confirmed_at')->delete();
        EmailCode::query()->create([
            'user_id' => $user->id, 'claim_id' => $claim->id, 'domain' => $domain, 'code_hash' => $this->hash($code, $claim),
            'expires_at' => now()->addMinutes(self::CODE_MINUTES),
        ]);
        ClaimEvents::record($claim, 'work_email_sent', $user->id, ['domain' => $domain]);

        // Sent immediately (not queued) so the code is never stored in the jobs table.
        Notification::route('mail', $email)->notifyNow(new PlatformNotice('verification_update', 'Your confirmation code', [
            'Your code is '.$code.'. It expires in '.self::CODE_MINUTES.' minutes.',
            'Someone asked to confirm that this work address belongs to them. If that was not you, ignore this e-mail.',
        ]));
    }

    private function hash(string $code, VerificationClaim $claim): string
    {
        return hash_hmac('sha256', $claim->ulid.'|'.$code, (string) config('app.key'));
    }

    private function domainOf(string $email): string
    {
        $email = mb_strtolower(trim($email));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Enter a valid e-mail address.']);
        }

        $domain = substr($email, strrpos($email, '@') + 1);
        $parts = explode('.', $domain);
        $candidates = [];
        for ($i = 0; $i < count($parts) - 1; $i++) {
            $candidates[] = implode('.', array_slice($parts, $i));
        }
        if (BlockedDomain::query()->whereIn('domain', $candidates)->exists()) {
            throw ValidationException::withMessages(['email' => 'Personal or disposable e-mail providers cannot confirm an affiliation.']);
        }
        if ($reason = $this->rules->refusal($domain)) {
            throw ValidationException::withMessages(['email' => $reason]);
        }

        return $domain;
    }

    private function websiteDomain(Organization $organization): ?string
    {
        $host = $organization->website_url ? parse_url($organization->website_url, PHP_URL_HOST) : null;

        return is_string($host) ? (string) preg_replace('/^www\./', '', strtolower($host)) : null;
    }
}
