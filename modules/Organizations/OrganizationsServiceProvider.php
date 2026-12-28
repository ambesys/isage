<?php

namespace Modules\Organizations;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Modules\Organizations\Console\FollowUpRorUpdates;
use Modules\Organizations\Console\PurgeInvitations;
use Modules\Organizations\Contracts\OrganizationPeople;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Policies\OrganizationPolicy;
use Modules\Organizations\Ror\FollowRorChanges;
use Modules\Organizations\Services\NoOrganizationPeople;
use Modules\Organizations\Services\OrganizationsPersonalData;
use Modules\Shared\ModuleServiceProvider;

class OrganizationsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'organizations';
    }

    public function register(): void
    {
        // Replaced by the Search module.
        $this->app->bindIf(OrganizationPeople::class, NoOrganizationPeople::class);
        $this->app->tag([OrganizationsPersonalData::class], 'personal-data');
        $this->app->tag([FollowRorChanges::class], 'ror-followers');
    }

    protected function bootModule(): void
    {
        Gate::policy(Organization::class, OrganizationPolicy::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('ror:follow-up')->dailyAt('07:20')->withoutOverlapping();
            $schedule->command('organizations:purge-invitations')->dailyAt('03:47');
        });

        if ($this->app->runningInConsole()) {
            $this->commands([FollowUpRorUpdates::class, PurgeInvitations::class]);
        }
    }
}
