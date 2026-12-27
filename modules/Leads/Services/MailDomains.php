<?php

namespace Modules\Leads\Services;

/** Can this domain receive e-mail at all? Asks DNS only, never the mail server. */
class MailDomains
{
    public function receivesMail(string $domain): bool
    {
        return checkdnsrr($domain.'.', 'MX') || checkdnsrr($domain.'.', 'A');
    }
}
