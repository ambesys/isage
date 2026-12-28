<?php

namespace Modules\Notifications\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Modules\Identity\Events\DataRequestUpdated;
use Modules\Identity\Events\NameChangeDecided;
use Modules\Identity\Events\PasswordChanged;
use Modules\Identity\Events\SignInAccountChanged;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;

/**
 * Welcome and security-alert notifications for Identity events.
 */
class SendAccountNotifications
{
    /** Name of the long-lived cookie that marks a browser as already known for an account. */
    public const DEVICE_COOKIE = 'known_device';

    public function verified(Verified $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $event->user->notify(new PlatformNotice(
            'welcome',
            'Welcome to '.brand('name'),
            [
                'Your e-mail address is confirmed and your free membership is now active.',
                'Complete your profile and choose which sections are public. Everything except your name is private until you decide otherwise.',
            ],
            'Go to your account',
            url('/app'),
        ));
    }

    public function login(Login $event): void
    {
        $user = $event->user;
        if (! $user instanceof User || app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }

        $marker = hash_hmac('sha256', 'device|'.$user->ulid, (string) config('app.key'));
        $known = request()->cookie(self::DEVICE_COOKIE) === $marker;
        Cookie::queue(self::DEVICE_COOKIE, $marker, 60 * 24 * 400, null, null, null, true, false, 'lax');

        // Skip the alert for the very first sign-in after registration.
        if ($known || $user->created_at->gt(now()->subMinutes(30))) {
            return;
        }

        $this->securityAlert($user, 'New sign-in to your account', 'Your account was signed in to from a browser we have not seen before.');
    }

    public function passwordChanged(PasswordReset|PasswordChanged $event): void
    {
        if ($event->user instanceof User) {
            $this->securityAlert($event->user, 'Your password was changed', 'The password for your account was just changed.');
        }
    }

    public function twoFactorEnabled(TwoFactorAuthenticationConfirmed $event): void
    {
        if ($event->user instanceof User) {
            $this->securityAlert($event->user, 'Two-factor authentication turned on', 'Two-factor authentication is now active on your account.');
        }
    }

    public function twoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        if ($event->user instanceof User) {
            $this->securityAlert($event->user, 'Two-factor authentication turned off', 'Two-factor authentication was removed from your account.');
        }
    }

    public function signInAccountChanged(SignInAccountChanged $event): void
    {
        $company = ucfirst($event->provider);
        $event->connected
            ? $this->securityAlert($event->user, "{$company} sign-in was connected", "Your account can now be opened with a {$company} account.")
            : $this->securityAlert($event->user, "{$company} sign-in was disconnected", "Your account can no longer be opened with {$company}.");
    }

    public function nameChangeDecided(NameChangeDecided $event): void
    {
        $name = $event->change->fullName();
        $event->change->user->notify($event->approved()
            ? new PlatformNotice('account_status', 'Your name was changed', ["Your profile, certificate and membership card now show {$name}.", 'Your '.id_label().' and verification code stay the same.'], 'View your membership', url('/app/membership'))
            : new PlatformNotice('account_status', 'We did not change your name', ["You asked us to change your name to {$name}.", 'Our reason: '.$event->change->note, 'You can send a new request with more details.'], 'Open your profile', url('/app/profile/basics#h-name')));
    }

    public function dataRequest(DataRequestUpdated $event): void
    {
        $notice = match ($event->stage) {
            'export_ready' => new PlatformNotice('data_request', 'Your data export is ready', [
                'The archive contains your account, profile, membership, verification and notification data.',
                'The download link works for '.$event->context['days'].' days and only while you are signed in.',
            ], 'Download your data', (string) $event->context['url']),
            'deletion_scheduled' => new PlatformNotice('data_request', 'Your account is scheduled for deletion', [
                ...(isset($event->context['staff_reason']) ? ['Our staff scheduled this. Reason: '.$event->context['staff_reason']] : []),
                'Your account and profile will be deleted on '.$event->context['scheduled_for'].' (UTC). Your '.id_label().' stays reserved and will show as closed.',
                'Changed your mind? Cancel any time before then on the Your data page.',
            ], 'Cancel deletion', url('/app/settings/data')),
            'deletion_cancelled' => new PlatformNotice('data_request', 'Account deletion cancelled', [$event->user?->isActive() ? 'Your account will not be deleted and is active again.' : 'Your account will not be deleted. It is still suspended.']),
            'deletion_completed' => new PlatformNotice('data_request', 'Your account has been deleted', [
                'Your account, profile and documents have been removed. Your former '.id_label().' now shows as closed.',
                'This is the last message we will send to this address.',
            ]),
            default => null,
        };

        if ($notice === null) {
            return;
        }

        // After anonymisation the account no longer holds the address, so the final message goes to it directly.
        $event->user
            ? $event->user->notify($notice)
            : Notification::route('mail', (string) $event->email)->notify($notice);
    }

    private function securityAlert(User $user, string $title, string $line): void
    {
        $user->notify(new PlatformNotice('security_alert', $title, [
            $line.' Time: '.now()->toDayDateTimeString().' (UTC).',
            'If this was you, no action is needed. If not, reset your password straight away and contact us.',
        ], 'Review security settings', url('/app/settings/security')));
    }
}
