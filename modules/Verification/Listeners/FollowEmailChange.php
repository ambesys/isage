<?php

namespace Modules\Verification\Listeners;

use Illuminate\Support\Str;
use Modules\Identity\Events\EmailChanged;
use Modules\Identity\Events\EmailChangeUndone;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationEvent;
use Modules\Verification\Services\ClaimEffects;
use Modules\Verification\Services\ClaimEvents;
use Modules\Verification\Services\VerificationNotifier;

/**
 * A member who leaves an address may have left the institution too. Badges for
 * an e-mail address at the old domain therefore end. A new one needs the usual
 * code, also when the new address is at an institution.
 */
class FollowEmailChange
{
    private const EVENT = 'ended_by_email_change';

    public function __construct(private readonly ClaimEffects $effects, private readonly VerificationNotifier $notifier) {}

    public function changed(EmailChanged $event): void
    {
        $old = Str::afterLast($event->change->old_email, '@');
        if ($old === Str::afterLast($event->change->new_email, '@')) {
            return;
        }

        foreach ($this->claims($event->user->id, ClaimStatus::Approved) as $claim) {
            if ($this->domain($claim) !== $old) {
                continue;
            }
            $claim->forceFill(['status' => ClaimStatus::Expired])->save();
            ClaimEvents::record($claim, self::EVENT, $event->user->id, ['change' => $event->change->ulid]);
            $this->effects->withdrawn($claim);
            $this->notifier->toRequester($claim->request, 'Your work e-mail badge ended', [
                'You changed your address from '.$old.' to another domain, so the badge "Email at '.$old.' confirmed" for "'.$claim->claim_summary.'" was removed.',
                'If you still work there, or have a new work address, you can confirm it again under Edit profile → Verification.',
            ]);
        }
    }

    /** The member never left the old address, so the badges come back for the rest of their time. */
    public function undone(EmailChangeUndone $event): void
    {
        foreach ($this->claims($event->user->id, ClaimStatus::Expired) as $claim) {
            $last = $claim->events->last();
            if ($last?->event !== self::EVENT || ($last->meta['change'] ?? null) !== $event->change->ulid || $claim->expires_at?->isPast() || $this->hasNewer($claim)) {
                continue;
            }
            $claim->forceFill(['status' => ClaimStatus::Approved])->save();
            ClaimEvents::record($claim, 'restored', null, ['change' => $event->change->ulid]);
            $this->effects->approved($claim);
        }
    }

    /** @return iterable<VerificationClaim> */
    private function claims(int $userId, ClaimStatus $status): iterable
    {
        return VerificationClaim::query()->with(['request', 'events'])->where('claim_type', ClaimType::EmailDomain)->where('status', $status)
            ->whereHas('request', fn ($q) => $q->where('requester_user_id', $userId))->get();
    }

    private function domain(VerificationClaim $claim): ?string
    {
        return $claim->events->last(fn (VerificationEvent $e) => $e->event === 'work_email_confirmed')?->meta['domain'] ?? null;
    }

    private function hasNewer(VerificationClaim $claim): bool
    {
        return VerificationClaim::query()->where('claimable_type', $claim->claimable_type)->where('claimable_id', $claim->claimable_id)->where('claim_type', $claim->claim_type)
            ->where('id', '>', $claim->id)->whereIn('status', [ClaimStatus::Pending, ClaimStatus::MoreInfo, ClaimStatus::Approved])->exists();
    }
}
