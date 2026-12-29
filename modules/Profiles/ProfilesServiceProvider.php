<?php

namespace Modules\Profiles;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Modules\Identity\Events\EmailChangeUndone;
use Modules\Identity\Events\IndividualRegistered;
use Modules\Identity\Events\NameChangeDecided;
use Modules\Organizations\Events\OrganizationsMerged;
use Modules\Profiles\Actions\OrcidSignIn;
use Modules\Profiles\Console\PurgeProfileViews;
use Modules\Profiles\Contracts\BlockChecker;
use Modules\Profiles\Contracts\ClaimBadges;
use Modules\Profiles\Contracts\ConnectionChecker;
use Modules\Profiles\Contracts\ProfilePublications;
use Modules\Profiles\Contracts\RelatedProfiles;
use Modules\Profiles\Listeners\ApplyApprovedName;
use Modules\Profiles\Listeners\CreateProfileForNewMember;
use Modules\Profiles\Listeners\EndOrcidSignIn;
use Modules\Profiles\Listeners\MoveProfileItemsToMergedOrganization;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\NoBlocks;
use Modules\Profiles\Services\NoClaimBadges;
use Modules\Profiles\Services\NoConnections;
use Modules\Profiles\Services\NoPublications;
use Modules\Profiles\Services\NoRelatedProfiles;
use Modules\Profiles\Services\OrcidSignInMethod;
use Modules\Profiles\Services\ProfileEditor;
use Modules\Profiles\Services\ProfilesPersonalData;
use Modules\Shared\ModuleServiceProvider;

class ProfilesServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'profiles';
    }

    public function register(): void
    {
        // Replaced by the Networking module.
        $this->app->bindIf(BlockChecker::class, NoBlocks::class);
        // Replaced by the Networking module in Phase 5a, story 4.
        $this->app->bindIf(ConnectionChecker::class, NoConnections::class);
        // Replaced by the Verification module.
        $this->app->bindIf(ClaimBadges::class, NoClaimBadges::class);
        // Replaced by the Publications module.
        $this->app->bindIf(ProfilePublications::class, NoPublications::class);
        // Replaced by the Search module.
        $this->app->bindIf(RelatedProfiles::class, NoRelatedProfiles::class);
        $this->app->tag([ProfilesPersonalData::class], 'personal-data');
        $this->app->tag([OrcidSignInMethod::class], 'sign-in-methods');
        $this->app->tag([OrcidSignIn::class], 'sign-up-proofs');
    }

    protected function bootModule(): void
    {
        // The member's own public page, for "View profile" in the "Me" menu of both top bars.
        $profileUrl = fn (): ?string => Auth::check() ? IndividualProfile::query()->firstWhere('user_id', Auth::id())?->publicUrl() : null;
        Inertia::share('profileUrl', $profileUrl);
        // Beside every tab of Edit profile, also the tabs of other modules.
        $onEditor = fn (string $method): \Closure => fn (): ?array => Auth::check() && request()->is('app/profile/*')
            && ($profile = IndividualProfile::query()->firstWhere('user_id', Auth::id())) ? app(ProfileEditor::class)->{$method}($profile) : null;
        Inertia::share('profileProgress', $onEditor('progress'));
        Inertia::share('profileNav', $onEditor('navigation'));
        View::composer('components.layout.header', fn ($view) => $view->with('profileUrl', $profileUrl()));

        Event::listen(IndividualRegistered::class, CreateProfileForNewMember::class);
        Event::listen(IndividualRegistered::class, [OrcidSignIn::class, 'connectNewMember']); // after the profile
        Event::listen(EmailChangeUndone::class, EndOrcidSignIn::class);
        Event::listen(NameChangeDecided::class, ApplyApprovedName::class);
        Event::listen(OrganizationsMerged::class, MoveProfileItemsToMergedOrganization::class);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('profiles:purge-views')->dailyAt('03:35');
        });
        if ($this->app->runningInConsole()) {
            $this->commands([PurgeProfileViews::class]);
        }
    }
}
