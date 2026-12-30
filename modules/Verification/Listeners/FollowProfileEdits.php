<?php

namespace Modules\Verification\Listeners;

use Illuminate\Validation\ValidationException;
use Modules\Profiles\Events\ProfileItemChanged;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Services\ClaimEffects;
use Modules\Verification\Services\ClaimEvents;
use Modules\Verification\Services\VerificationNotifier;

/**
 * A check covers what the entry said at that moment. When the member changes
 * the entry, its badges end. While a check is open, the entry stays as it is.
 */
class FollowProfileEdits
{
    private const EVENT = 'ended_by_edit';

    private const TYPES = [ClaimType::EmailDomain, ClaimType::Affiliation, ClaimType::Appointment, ClaimType::Degree, ClaimType::ProfessionalCert];

    public function __construct(private readonly ClaimEffects $effects, private readonly VerificationNotifier $notifier) {}

    public function handle(ProfileItemChanged $event): void
    {
        $claims = VerificationClaim::query()->with(['request', 'events'])->whereIn('claim_type', self::TYPES)
            ->where('claimable_type', $event->item->getMorphClass())->where('claimable_id', $event->item->getKey())->get();

        if ($claims->contains(fn (VerificationClaim $c) => $c->status->isOpen())) {
            throw ValidationException::withMessages(['entry' => 'This entry is being checked, so it cannot be changed now. Withdraw the request under Edit profile → Verification first, or wait for the decision.']);
        }

        foreach ($claims as $claim) {
            if ($claim->status === ClaimStatus::Expired && $claim->events->last()?->event === FollowEmailChange::EVENT) {
                // Undoing the e-mail change must not bring this badge back.
                ClaimEvents::record($claim, self::EVENT, $event->staffId ?? $event->item->user_id);
            }
            if (! $claim->isCurrentlyApproved()) {
                continue;
            }

            $claim->forceFill(['status' => ClaimStatus::Withdrawn])->save();
            ClaimEvents::record($claim, self::EVENT, $event->staffId ?? $event->item->user_id);
            $this->effects->withdrawn($claim);
            $this->notifier->toRequester($claim->request, 'A badge on your profile ended', [
                ($event->staffId === null ? 'You changed' : 'Our staff changed').' an entry that was checked as "'.$claim->claim_summary.'". The check does not cover the new text, so its badge was removed.',
                'You can ask for a new check under Edit profile → Verification.',
            ]);
        }
    }
}
