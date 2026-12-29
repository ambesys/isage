<?php

namespace Modules\Identity;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Modules\Identity\Actions\GoogleSignIn;
use Modules\Identity\Console\GrantStaffRole;
use Modules\Identity\Console\ProcessDataRequests;
use Modules\Identity\Console\PurgeAccountIpHashes;
use Modules\Identity\Events\IndividualRegistered;
use Modules\Identity\Http\Middleware\EnsureAccountActive;
use Modules\Identity\Http\Middleware\EnsureStaff;
use Modules\Identity\Models\User;
use Modules\Shared\ModuleServiceProvider;

class IdentityServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'identity';
    }

    public function register(): void
    {
        $this->app->tag([GoogleSignIn::class], 'sign-up-proofs');
    }

    protected function bootModule(): void
    {
        $router = $this->app['router'];
        $router->aliasMiddleware('account.active', EnsureAccountActive::class);
        $router->aliasMiddleware('staff', EnsureStaff::class);

        // Sign-in and sign-up pages send members to their dashboard, not to the home page, where it looks as if nothing happened.
        RedirectIfAuthenticated::redirectUsing(fn () => route('app.dashboard'));

        // Super Administrator implicitly holds every permission.
        Gate::before(fn ($user, string $ability) => $user instanceof User && $user->hasRole('super_admin') ? true : null);

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });

        Event::listen(IndividualRegistered::class, [GoogleSignIn::class, 'connectNewMember']);
        Event::listen(Registered::class, [GoogleSignIn::class, 'announceVerified']);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('accounts:process-data-requests')->hourly()->withoutOverlapping();
            $schedule->command('accounts:purge-ip-hashes')->daily()->withoutOverlapping();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([GrantStaffRole::class, ProcessDataRequests::class, PurgeAccountIpHashes::class]);
        }
    }
}
