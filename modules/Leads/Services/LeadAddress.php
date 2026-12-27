<?php

namespace Modules\Leads\Services;

/**
 * Cleans one address and says why it cannot be used. Addresses are never
 * "corrected" to another domain: the result could belong to someone else.
 */
class LeadAddress
{
    private const TYPO_DOMAINS = [
        'gmial.com', 'gmal.com', 'gmai.com', 'gamil.com', 'gmali.com', 'gmaill.com', 'gnail.com', 'grnail.com', 'gmail.co', 'gmail.con', 'gmail.cm', 'gmail.om', 'gmail.comm',
        'yahooo.com', 'yaho.com', 'yhoo.com', 'yahho.com', 'yahoo.co', 'yahoo.con', 'yahoo.cm',
        'hotmial.com', 'hotmal.com', 'hotmai.com', 'hotmail.co', 'hotmail.con', 'outlok.com', 'outlook.co', 'rediffmai.com', 'redifmail.com', 'rediffmail.co',
    ];

    /** Shared mailboxes: rarely one person. */
    private const ROLE_NAMES = [
        'info', 'admin', 'administrator', 'office', 'contact', 'support', 'help', 'helpdesk', 'sales', 'enquiry', 'enquiries', 'noreply', 'no-reply', 'donotreply',
        'postmaster', 'webmaster', 'hostmaster', 'abuse', 'mailer-daemon', 'registrar', 'principal', 'hr', 'jobs', 'careers', 'accounts', 'billing', 'marketing',
        'news', 'newsletter', 'editor', 'editors', 'editorial', 'submission', 'submissions', 'manuscript', 'publication', 'publications',
    ];

    /** @return array{email: string, problem: string|null} problem: invalid | typo | shared | number */
    public static function check(string $raw, bool $fromText = false): array
    {
        $email = mb_strtolower(trim($raw, " \t\n\r\0\x0B<>()[]{}\"'`,;:."));
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        $problem = match (true) {
            mb_strlen($email) > 254, filter_var($email, FILTER_VALIDATE_EMAIL) === false => 'invalid',
            in_array($domain, self::TYPO_DOMAINS, true) => 'typo',
            in_array($name, self::ROLE_NAMES, true) => 'shared',
            // In running text a list number is often stuck to the address: "3rachana@…".
            $fromText && preg_match('/^\d+[._-]*[a-z]/', $name) === 1 => 'number',
            default => null,
        };

        return ['email' => $email, 'problem' => $problem];
    }
}
