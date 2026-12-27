<?php

namespace Modules\Admin;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Admin\Console\CheckServer;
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
            $this->commands([CheckServer::class, SeedTestData::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('server:check')->everyFifteenMinutes();
        });
    }
}
