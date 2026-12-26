<?php

namespace Modules\Profiles;

use Illuminate\Support\Facades\Event;
use Modules\Identity\Events\IndividualRegistered;
use Modules\Organizations\Events\OrganizationsMerged;
use Modules\Profiles\Contracts\ClaimBadges;
use Modules\Profiles\Contracts\ConnectionChecker;
use Modules\Profiles\Listeners\CreateProfileForNewMember;
use Modules\Profiles\Listeners\MoveProfileItemsToMergedOrganization;
use Modules\Profiles\Services\NoClaimBadges;
use Modules\Profiles\Services\NoConnections;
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
        // Replaced by the Networking module in Phase 5a.
        $this->app->bindIf(ConnectionChecker::class, NoConnections::class);
        // Replaced by the Verification module.
        $this->app->bindIf(ClaimBadges::class, NoClaimBadges::class);
        $this->app->tag([ProfilesPersonalData::class], 'personal-data');
    }

    protected function bootModule(): void
    {
        Event::listen(IndividualRegistered::class, CreateProfileForNewMember::class);
        Event::listen(OrganizationsMerged::class, MoveProfileItemsToMergedOrganization::class);
    }
}
