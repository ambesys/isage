<?php

namespace Modules\Platform;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Modules\Platform\Console\AddFirstPosts;
use Modules\Platform\Console\ExportPublicIds;
use Modules\Platform\Console\PurgeAuditIpHashes;
use Modules\Platform\Console\PurgeContactMessages;
use Modules\Platform\Console\PurgeMissingPages;
use Modules\Platform\Console\ReservePublicIds;
use Modules\Platform\Events\SettingsUpdated;
use Modules\Platform\Http\Middleware\EnsureDirectoryOpen;
use Modules\Platform\Http\Middleware\HandleInertiaRequests;
use Modules\Platform\Listeners\ApplyBrandedSender;
use Modules\Platform\Listeners\SkipTestAddresses;
use Modules\Platform\Services\Audit;
use Modules\Platform\Services\PlatformPersonalData;
use Modules\Platform\Services\Settings;
use Modules\Shared\ModuleServiceProvider;

class PlatformServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'platform';
    }

    public function register(): void
    {
        $this->app->tag([PlatformPersonalData::class], 'personal-data');

        // Scoped, not singleton: queue workers run for a long time and must re-read the
        // settings for each job, or certificates and emails keep an old brand.
        $this->app->scoped(Settings::class, fn ($app) => new Settings($app['cache.store']));
    }

    protected function bootModule(): void
    {
        $this->app['router']->aliasMiddleware('inertia', HandleInertiaRequests::class);
        $this->app['router']->aliasMiddleware('directory.open', EnsureDirectoryOpen::class);

        Event::listen(MessageSending::class, SkipTestAddresses::class);
        Event::listen(MessageSending::class, ApplyBrandedSender::class);

        Event::listen(SettingsUpdated::class, function (SettingsUpdated $event): void {
            app(Audit::class)->record('settings.updated', null, $event->changes, $event->actorUserId, $event->actorUserId ? 'admin' : 'system');
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('audit:purge-ip-hashes')->daily()->withoutOverlapping();
            $schedule->command('seo:purge-missing-pages')->dailyAt('03:40');
            $schedule->command('support:purge')->dailyAt('03:42');
            // A failed job can contain an e-mail address.
            $schedule->command('queue:prune-failed', ['--hours' => 30 * 24])->dailyAt('03:43');
        });

        if ($this->app->runningInConsole()) {
            $this->commands([AddFirstPosts::class, ExportPublicIds::class, PurgeAuditIpHashes::class, PurgeContactMessages::class, PurgeMissingPages::class, ReservePublicIds::class]);
        }
    }
}
