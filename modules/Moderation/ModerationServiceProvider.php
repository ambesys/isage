<?php

namespace Modules\Moderation;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Moderation\Console\PurgeModerationCases;
use Modules\Moderation\Contracts\ReportablePosts;
use Modules\Moderation\Services\ModerationPersonalData;
use Modules\Moderation\Services\NoReportablePosts;
use Modules\Shared\ModuleServiceProvider;

class ModerationServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'moderation';
    }

    public function register(): void
    {
        $this->app->bindIf(ReportablePosts::class, NoReportablePosts::class);
        $this->app->tag([ModerationPersonalData::class], 'personal-data');
    }

    protected function bootModule(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('moderation:purge')->dailyAt('03:45');
        });
        if ($this->app->runningInConsole()) {
            $this->commands([PurgeModerationCases::class]);
        }
    }
}
