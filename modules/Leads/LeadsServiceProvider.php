<?php

namespace Modules\Leads;

use Illuminate\Auth\Events\Verified;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Modules\Leads\Console\CheckLeadDomains;
use Modules\Leads\Console\PurgeLeads;
use Modules\Leads\Listeners\MarkLeadAsJoined;
use Modules\Leads\Services\LeadsPersonalData;
use Modules\Shared\ModuleServiceProvider;

class LeadsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'leads';
    }

    public function register(): void
    {
        $this->app->tag([LeadsPersonalData::class], 'personal-data');
    }

    protected function bootModule(): void
    {
        Event::listen(Verified::class, MarkLeadAsJoined::class);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('leads:check-domains')->everyTenMinutes()->withoutOverlapping(30);
            $schedule->command('leads:purge')->dailyAt('03:55');
        });
        if ($this->app->runningInConsole()) {
            $this->commands([CheckLeadDomains::class, PurgeLeads::class]);
        }
    }
}
