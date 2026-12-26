<?php

namespace Modules\Publications;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Profiles\Contracts\ProfilePublications;
use Modules\Publications\Console\UpdateCitations;
use Modules\Publications\Services\MemberPublications;
use Modules\Publications\Services\PublicationsPersonalData;
use Modules\Shared\ModuleServiceProvider;

class PublicationsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'publications';
    }

    public function register(): void
    {
        $this->app->bind(ProfilePublications::class, MemberPublications::class);
        $this->app->tag([PublicationsPersonalData::class], 'personal-data');
    }

    protected function bootModule(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('publications:citations')->dailyAt('04:10')->withoutOverlapping(120)->runInBackground();
        });
        if ($this->app->runningInConsole()) {
            $this->commands([UpdateCitations::class]);
        }
    }
}
