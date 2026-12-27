<?php

namespace Modules\Admin;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Admin\Console\RecordStatistics;
use Modules\Admin\Console\SeedTestData;
use Modules\Shared\ModuleServiceProvider;

class AdminServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'admin';
    }

    protected function bootModule(): void
    {
        if ($this->app->runningInConsole()) {
            $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('statistics:record')->dailyAt('23:50')->withoutOverlapping());
            $this->commands([SeedTestData::class, RecordStatistics::class]);
        }
    }
}
