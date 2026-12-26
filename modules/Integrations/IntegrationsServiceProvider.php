<?php

namespace Modules\Integrations;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Integrations\Console\LoadSubjects;
use Modules\Integrations\Console\RollBackRor;
use Modules\Integrations\Console\SyncRor;
use Modules\Shared\ModuleServiceProvider;

class IntegrationsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'integrations';
    }

    protected function bootModule(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // Runs as its own process: the import takes longer than a queued job may.
            $schedule->command('ror:sync')->monthlyOn(20, '03:10')->withoutOverlapping(180)->runInBackground()
                ->when(fn () => (bool) config('integrations.ror.sync_enabled'));
        });

        if ($this->app->runningInConsole()) {
            $this->commands([SyncRor::class, RollBackRor::class, LoadSubjects::class]);
        }
    }
}
