<?php

namespace Modules\Membership;

use Illuminate\Auth\Events\Verified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Modules\Identity\Events\AcademicRolesChanged;
use Modules\Identity\Events\AccountStatusChanged;
use Modules\Identity\Events\IndividualRegistered;
use Modules\Identity\Events\NameChangeDecided;
use Modules\Membership\Console\BackfillMemberships;
use Modules\Membership\Console\PurgeVerificationLookups;
use Modules\Membership\Console\RegenerateCertificates;
use Modules\Membership\Listeners\MembershipLifecycleListener;
use Modules\Membership\Models\Membership;
use Modules\Membership\Services\CurrentMemberships;
use Modules\Membership\Services\MemberPassPresenter;
use Modules\Membership\Services\MembershipPersonalData;
use Modules\Membership\Services\OrganizationMembershipPart;
use Modules\Membership\Services\PartnerKeyPart;
use Modules\Organizations\Events\OrganizationApproved;
use Modules\Organizations\Events\OrganizationsMerged;
use Modules\Organizations\Events\OrganizationTypeChanged;
use Modules\Shared\Contracts\ActiveMemberships;
use Modules\Shared\Contracts\MemberPass;
use Modules\Shared\ModuleServiceProvider;
use Modules\Shared\Support\ClientNetwork;

class MembershipServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'membership';
    }

    public function register(): void
    {
        $this->app->bind(ActiveMemberships::class, CurrentMemberships::class);
        $this->app->bind(MemberPass::class, MemberPassPresenter::class);
        $this->app->tag([MembershipPersonalData::class], 'personal-data');
        $this->app->tag([OrganizationMembershipPart::class, PartnerKeyPart::class], 'organization-workspace');
    }

    protected function bootRoutes(): void
    {
        parent::bootRoutes();

        if (! $this->app->routesAreCached() && is_file($api = $this->modulePath('routes/api.php'))) {
            $this->app['router']->middleware('api')->prefix('api')->name('api.')->group($api);
        }
    }

    protected function bootModule(): void
    {
        // The member's own ID, for the "Me" menu in both top bars.
        $memberId = fn (): ?string => Auth::check() ? Membership::query()->firstWhere('user_id', Auth::id())?->displayId() : null;
        Inertia::share('memberId', $memberId);
        View::composer('components.layout.header', fn ($view) => $view->with('memberId', $memberId()));

        Event::listen(IndividualRegistered::class, [MembershipLifecycleListener::class, 'registered']);
        Event::listen(Verified::class, [MembershipLifecycleListener::class, 'verified']);
        Event::listen(NameChangeDecided::class, [MembershipLifecycleListener::class, 'nameChangeDecided']);
        Event::listen(OrganizationApproved::class, [MembershipLifecycleListener::class, 'organizationApproved']);
        Event::listen(AcademicRolesChanged::class, [MembershipLifecycleListener::class, 'rolesChanged']);
        Event::listen(OrganizationsMerged::class, [MembershipLifecycleListener::class, 'organizationsMerged']);
        Event::listen(OrganizationTypeChanged::class, [MembershipLifecycleListener::class, 'organizationTypeChanged']);
        Event::listen(AccountStatusChanged::class, [MembershipLifecycleListener::class, 'accountStatusChanged']);

        // Public verification: 30/minute and 300/day per visitor (docs §4).
        // VerificationLookup adds a site-wide cap on failed lookups.
        RateLimiter::for('verify', fn (Request $request) => [
            Limit::perMinute(30)->by('verify-m|'.ClientNetwork::key($request->ip())),
            Limit::perDay(300)->by('verify-d|'.ClientNetwork::key($request->ip())),
        ]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('membership:purge-lookups')->daily()->withoutOverlapping();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([BackfillMemberships::class, PurgeVerificationLookups::class, RegenerateCertificates::class]);
        }
    }
}
