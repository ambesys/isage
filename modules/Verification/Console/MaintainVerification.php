<?php

namespace Modules\Verification\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Verification\Actions\MemberClaimActions;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Enums\RequestStatus;
use Modules\Verification\Jobs\PurgeVerificationEvidence;
use Modules\Verification\Models\EmailCode;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;
use Modules\Verification\Services\ClaimEffects;
use Modules\Verification\Services\ClaimEvents;
use Modules\Verification\Services\EvidenceStore;
use Modules\Verification\Services\VerificationNotifier;

/**
 * Daily: expire claims, warn 30 days before expiry, withdraw requests whose
 * "more information" deadline passed, and purge old evidence.
 */
class MaintainVerification extends Command
{
    protected $signature = 'verification:maintain';

    protected $description = 'Expire claims, send expiry warnings, withdraw stale requests and purge old evidence';

    public function handle(ClaimEffects $effects, VerificationNotifier $notifier, EvidenceStore $store): int
    {
        $expired = 0;
        VerificationClaim::query()->with('request')->where('status', ClaimStatus::Approved)->whereNotNull('expires_at')->where('expires_at', '<=', now())
            ->each(function (VerificationClaim $claim) use ($effects, $notifier, &$expired) {
                DB::transaction(function () use ($claim, $effects) {
                    $claim->forceFill(['status' => ClaimStatus::Expired])->save();
                    ClaimEvents::record($claim, 'expired');
                    $effects->withdrawn($claim);
                });
                $notifier->toRequester($claim->request, 'Verification expired', ['The verification of "'.$claim->claim_summary.'" has expired and its badge was removed. You can confirm it again at any time.'], 'verification_expiring');
                $expired++;
            });

        $warned = 0;
        VerificationClaim::query()->with('request')->where('status', ClaimStatus::Approved)->whereNull('expiry_warned_at')
            ->whereBetween('expires_at', [now(), now()->addDays(30)])
            ->each(function (VerificationClaim $claim) use ($notifier, &$warned) {
                $claim->forceFill(['expiry_warned_at' => now()])->save();
                $notifier->toRequester($claim->request, 'Verification expiring soon', ['The verification of "'.$claim->claim_summary.'" expires on '.$claim->expires_at?->toFormattedDateString().'. Confirm it again to keep the badge.'], 'verification_expiring');
                $warned++;
            });

        $withdrawn = 0;
        VerificationRequest::query()->where('status', RequestStatus::MoreInfoRequested)
            ->where('more_info_requested_at', '<=', now()->subDays((int) settings('verification.more_info_timeout_days')))
            ->each(function (VerificationRequest $request) use ($notifier, $store, &$withdrawn) {
                MemberClaimActions::close($request, 'withdrawn', null, false, $store);
                $notifier->toRequester($request, 'Verification request withdrawn', ['We did not receive the requested information in time, so the request was withdrawn. You can submit a new one at any time.']);
                $withdrawn++;
            });

        // Codes nobody used. A used one still shows staff that the domain was confirmed.
        EmailCode::query()->whereNull('confirmed_at')->where('expires_at', '<', now()->subDays(30))->delete();

        PurgeVerificationEvidence::dispatch();

        $this->info("Expired {$expired}, warned {$warned}, withdrew {$withdrawn}; evidence purge queued.");

        return self::SUCCESS;
    }
}
