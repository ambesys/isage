<?php

namespace Modules\Verification;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Inertia\Inertia;
use Modules\Identity\Events\EmailChanged;
use Modules\Identity\Events\EmailChangeUndone;
use Modules\Organizations\Events\OrganizationClaimSubmitted;
use Modules\Organizations\Events\OrganizationsMerged;
use Modules\Profiles\Contracts\ClaimBadges;
use Modules\Profiles\Events\OrcidConnected;
use Modules\Profiles\Events\OrcidDisconnected;
use Modules\Profiles\Events\ProfileItemChanged;
use Modules\Publications\Events\PublicationRewritten;
use Modules\Publications\Models\PublicationClaim;
use Modules\Shared\Contracts\CheckedTitles;
use Modules\Shared\Contracts\MemberCardDetails;
use Modules\Shared\ModuleServiceProvider;
use Modules\Verification\Console\MaintainVerification;
use Modules\Verification\Console\ScanEvidence;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Listeners\CloseAuthorshipChecks;
use Modules\Verification\Listeners\CreateOrganizationVerification;
use Modules\Verification\Listeners\FollowEmailChange;
use Modules\Verification\Listeners\FollowOrcidConnection;
use Modules\Verification\Listeners\FollowProfileEdits;
use Modules\Verification\Listeners\MoveVerificationToMergedOrganization;
use Modules\Verification\Models\VerificationRequest;
use Modules\Verification\Services\AffiliationRequestsPart;
use Modules\Verification\Services\ApprovedClaimBadges;
use Modules\Verification\Services\ApprovedTitles;
use Modules\Verification\Services\CardDetails;
use Modules\Verification\Services\VerificationPersonalData;

class VerificationServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'verification';
    }

    public function register(): void
    {
        $this->app->bind(ClaimBadges::class, ApprovedClaimBadges::class);
        $this->app->bind(MemberCardDetails::class, CardDetails::class);
        $this->app->bind(CheckedTitles::class, ApprovedTitles::class);
        $this->app->tag([VerificationPersonalData::class], 'personal-data');
        $this->app->tag([AffiliationRequestsPart::class], 'organization-workspace');
    }

    protected function bootModule(): void
    {
        // The number on the tab "Verification": requests where we wait for the member.
        Inertia::share('verificationWaiting', fn (): int => Auth::check() && request()->is('app/profile/*')
            ? VerificationRequest::query()->where('requester_user_id', Auth::id())->whereHas('claims', fn ($q) => $q->where('status', ClaimStatus::MoreInfo))->count() : 0);

        Event::listen(OrganizationClaimSubmitted::class, CreateOrganizationVerification::class);
        Event::listen(OrganizationsMerged::class, MoveVerificationToMergedOrganization::class);

        Event::listen(ProfileItemChanged::class, FollowProfileEdits::class);
        Event::listen(EmailChanged::class, [FollowEmailChange::class, 'changed']);
        Event::listen(EmailChangeUndone::class, [FollowEmailChange::class, 'undone']);
        Event::listen(OrcidConnected::class, [FollowOrcidConnection::class, 'connected']);
        Event::listen(OrcidDisconnected::class, [FollowOrcidConnection::class, 'disconnected']);

        PublicationClaim::deleting(fn (PublicationClaim $claim) => app(CloseAuthorshipChecks::class)->handle($claim));
        Event::listen(PublicationRewritten::class, fn (PublicationRewritten $event) => app(CloseAuthorshipChecks::class)->handle($event->claim));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('verification:maintain')->dailyAt('03:15')->withoutOverlapping();
            $schedule->command('verification:scan-evidence')->everyTenMinutes()->withoutOverlapping(60);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([MaintainVerification::class, ScanEvidence::class]);
        }
    }
}
