<?php

namespace Modules\Notifications\Listeners;

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Modules\Identity\Actions\ChangeEmail;
use Modules\Identity\Events\EmailChanged;
use Modules\Identity\Events\EmailChangeRequested;
use Modules\Identity\Events\EmailChangeUndone;
use Modules\Identity\Models\EmailChange;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Notifications\Notifications\PrivateLinkNotice;
use Modules\Shared\Support\MaskedEmail;

/**
 * Mails about a change of address. They go to the addresses themselves, not
 * through the account: the links must never appear in its notifications.
 */
class SendEmailChangeNotices
{
    public function requested(EmailChangeRequested $event): void
    {
        $change = $event->change;
        $this->mail($change->new_email, $event->taken
            ? new PlatformNotice('security_alert', 'You already have an account', [
                'Somebody asked to use this address for another account on '.brand('name').'. We did not allow it, because this address already belongs to an account.',
                'If this was you, sign in with this address. If not, you do not need to do anything.',
            ], 'Sign in', route('login'))
            : new PrivateLinkNotice('security_alert', 'Confirm your new e-mail address', [
                'Somebody asked to sign in to '.brand('name').' with this address from now on. Open the link and sign in to confirm it.',
                'The link works for '.ChangeEmail::LINK_HOURS.' hours. If this was not you, ignore this e-mail: nothing changes.',
            ], 'Confirm the address', URL::signedRoute('app.settings.email.confirm', $change)));

        $this->mail($change->old_email, new PrivateLinkNotice('security_alert', 'Someone asked to change your e-mail address', [
            'Your account would then use '.MaskedEmail::of($change->new_email).'. The change happens only if the new address is confirmed.',
            'If this was you, no action is needed.',
            'If this was not you, somebody knows your password. The button stops the change and secures your account. It works until '.$this->until($change).'.',
        ], 'This wasn\'t me', URL::signedRoute('email-change.stop', $change)));
    }

    public function changed(EmailChanged $event): void
    {
        $change = $event->change;
        $this->mail($change->old_email, new PrivateLinkNotice('security_alert', 'Your e-mail address was changed', [
            'Your account now uses '.MaskedEmail::of($change->new_email).'. You can no longer sign in with this address.',
            'If this was you, no action is needed.',
            'If this was not you, use the button. You get your account back with this address, and everyone else is signed out. It works until '.$this->until($change).'.',
        ], 'This wasn\'t me', URL::signedRoute('email-change.stop', $change)));

        $event->user->notify(new PlatformNotice('security_alert', 'Your e-mail address was changed', [
            'From now on you sign in with this address, and we write to you here.',
        ], 'Review security settings', url('/app/settings/account')));
    }

    public function undone(EmailChangeUndone $event): void
    {
        $event->user->notify(new PlatformNotice('security_alert', 'We secured your account', [
            'Somebody said that they did not ask to change the e-mail address of your account. We stopped the change, signed out every device, ended the password and disconnected Google and ORCID sign-in.',
            'Choose a new password with the link we sent you, then check your profile and settings. If something looks wrong, contact us.',
        ], 'Contact us', route('contact')));

        if ($event->restored) {
            $this->mail($event->change->new_email, new PlatformNotice('security_alert', 'This address was removed from an account', [
                'The change of address was undone from the previous address of the account. You can no longer sign in with this one.',
                'If the account is yours, contact us.',
            ], 'Contact us', route('contact')));
        }
    }

    private function mail(string $address, PlatformNotice $notice): void
    {
        Notification::route('mail', $address)->notify($notice);
    }

    private function until(EmailChange $change): string
    {
        return $change->undo_until->toDayDateTimeString().' (UTC)';
    }
}
