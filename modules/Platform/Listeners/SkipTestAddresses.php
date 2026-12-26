<?php

namespace Modules\Platform\Listeners;

use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;

/**
 * Test members have addresses that can never receive mail (RFC 2606). Each
 * message would bounce, and bounces make mail to real members look like spam.
 */
class SkipTestAddresses
{
    private const RESERVED = '/[@.](test|example|invalid|localhost)$/i';

    /** @return false|null false stops the message */
    public function handle(MessageSending $event): ?bool
    {
        $message = $event->message;
        $real = fn (array $addresses): array => array_values(array_filter($addresses, fn (Address $a) => ! preg_match(self::RESERVED, $a->getAddress())));

        $to = $real($message->getTo());
        $cc = $real($message->getCc());
        $bcc = $real($message->getBcc());
        if ($to === [] && $cc === [] && $bcc === []) {
            return false;
        }

        $message->to(...$to)->cc(...$cc)->bcc(...$bcc);

        return null;
    }
}
