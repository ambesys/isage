<?php

namespace Modules\Notifications;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Inertia\Inertia;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Modules\Identity\Events\DataRequestUpdated;
use Modules\Identity\Events\EmailChanged;
use Modules\Identity\Events\EmailChangeRequested;
use Modules\Identity\Events\EmailChangeUndone;
use Modules\Identity\Events\NameChangeDecided;
use Modules\Identity\Events\PasswordChanged;
use Modules\Identity\Events\SignInAccountChanged;
use Modules\Identity\Models\User;
use Modules\Notifications\Console\SendNews;
use Modules\Notifications\Listeners\SendAccountNotifications;
use Modules\Notifications\Listeners\SendEmailChangeNotices;
use Modules\Notifications\Listeners\TellStaffAboutContactMessage;
use Modules\Notifications\Services\NotificationsPersonalData;
use Modules\Platform\Events\ContactMessageReceived;
use Modules\Shared\ModuleServiceProvider;

class NotificationsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'notifications';
    }

    public function register(): void
    {
        $this->app->tag([NotificationsPersonalData::class], 'personal-data');
    }

    protected function bootModule(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SendNews::class]);
        }
        Event::listen(Login::class, [SendAccountNotifications::class, 'login']);
        Event::listen(PasswordReset::class, [SendAccountNotifications::class, 'passwordChanged']);
        Event::listen(PasswordChanged::class, [SendAccountNotifications::class, 'passwordChanged']);
        Event::listen(TwoFactorAuthenticationConfirmed::class, [SendAccountNotifications::class, 'twoFactorEnabled']);
        Event::listen(TwoFactorAuthenticationDisabled::class, [SendAccountNotifications::class, 'twoFactorDisabled']);
        Event::listen(NameChangeDecided::class, [SendAccountNotifications::class, 'nameChangeDecided']);
        Event::listen(SignInAccountChanged::class, [SendAccountNotifications::class, 'signInAccountChanged']);
        Event::listen(EmailChangeRequested::class, [SendEmailChangeNotices::class, 'requested']);
        Event::listen(EmailChanged::class, [SendEmailChangeNotices::class, 'changed']);
        Event::listen(EmailChangeUndone::class, [SendEmailChangeNotices::class, 'undone']);
        Event::listen(DataRequestUpdated::class, [SendAccountNotifications::class, 'dataRequest']);
        Event::listen(ContactMessageReceived::class, TellStaffAboutContactMessage::class);

        // Unread badge for the member-area menu.
        Inertia::share('unreadNotifications', function () {
            $user = Auth::user();

            return $user instanceof User ? $user->unreadNotifications()->count() : 0;
        });
    }
}
