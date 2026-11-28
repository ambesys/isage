<?php

namespace Modules\Platform\Listeners;

use Illuminate\Mail\Events\MessageSending;
use Modules\Platform\Services\Settings;
use Symfony\Component\Mime\Address;

/**
 * Replaces the framework's default From header with the DB-configured sender
 * name/address. Mail transport credentials remain in .env; only the display
 * identity is DB-driven. Messages that set an explicit, non-default sender
 * are left untouched.
 */
class ApplyBrandedSender
{
    public function __construct(private readonly Settings $settings) {}

    public function handle(MessageSending $event): void
    {
        $message = $event->message;
        $defaultAddress = config('mail.from.address');

        $from = $message->getFrom();
        $usesDefault = $from === [] || ($from[0]->getAddress() === $defaultAddress);

        if (! $usesDefault) {
            return;
        }

        $message->from(new Address(
            (string) $this->settings->get('email.from_address'),
            (string) $this->settings->get('email.from_name'),
        ));
    }
}
