<?php

namespace Modules\Membership\Services;

use Modules\Membership\Models\Membership;

/**
 * The PDF engine (DomPDF) cannot shape complex scripts (Arabic, Indic, …) and
 * ships no CJK font. Names in Latin, Greek or Cyrillic print as entered;
 * anything else needs the member's Latin-script version before a PDF is made.
 * The /verify page (HTML) always shows the real name.
 */
class CertificateName
{
    public static function printable(string $name): bool
    {
        return $name !== '' && preg_match('/^[\p{Latin}\p{Greek}\p{Cyrillic}\p{Common}\p{Inherited}]+$/u', $name) === 1;
    }

    public static function forMembership(Membership $membership): ?string
    {
        $name = trim($membership->holderName());
        if (self::printable($name)) {
            return $name;
        }

        $latin = trim((string) $membership->certificate_name_latin);

        return self::printable($latin) ? $latin : null;
    }
}
