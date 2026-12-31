<?php

namespace Modules\Leads;

use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Modules\Identity\Events\EmailChanged;
use Modules\Leads\Console\CheckLeadDomains;
use Modules\Leads\Console\ImportRelatedContacts;
use Modules\Leads\Console\PurgeLeads;
use Modules\Leads\Console\RemindMembersToInvite;
use Modules\Leads\Console\SendInvitations;
use Modules\Leads\Listeners\FollowEmailChange;
use Modules\Leads\Listeners\LinkInvitationToAccount;
use Modules\Leads\Listeners\MarkLeadAsJoined;
use Modules\Leads\Listeners\RememberWhoInvited;
use Modules\Leads\Services\LeadsPersonalData;
use Modules\Leads\Services\PersonalInvitations;
use Modules\Shared\Contracts\PersonalInvitation;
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
        $this->app->bind(PersonalInvitation::class, PersonalInvitations::class);
    }

    protected function bootModule(): void
    {
        Event::listen(Registered::class, LinkInvitationToAccount::class);
        Event::listen(Registered::class, RememberWhoInvited::class);
        Event::listen(Verified::class, MarkLeadAsJoined::class);
        Event::listen(EmailChanged::class, FollowEmailChange::class);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('leads:check-domains')->everyTenMinutes()->withoutOverlapping(30);
            $schedule->command('leads:send-invitations')->everyFiveMinutes()->withoutOverlapping(30);
            $schedule->command('leads:purge')->dailyAt('03:55');
            $schedule->command('leads:remind-members')->dailyAt('14:20')->withoutOverlapping(30);
        });
        if ($this->app->runningInConsole()) {
            $this->commands([CheckLeadDomains::class, ImportRelatedContacts::class, PurgeLeads::class, RemindMembersToInvite::class, SendInvitations::class]);
        }
    }
}
