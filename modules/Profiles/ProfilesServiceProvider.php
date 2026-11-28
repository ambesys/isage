<?php

namespace Modules\Profiles;

use Illuminate\Support\Facades\Event;
use Modules\Identity\Events\IndividualRegistered;
use Modules\Profiles\Contracts\ConnectionChecker;
use Modules\Profiles\Listeners\CreateProfileForNewMember;
use Modules\Profiles\Services\NoConnections;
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
    }

    protected function bootModule(): void
    {
        Event::listen(IndividualRegistered::class, CreateProfileForNewMember::class);
    }
}
