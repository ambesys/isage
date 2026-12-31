<?php

namespace Modules\Membership\Services;

use Modules\Identity\Support\PersonTitle;
use Modules\Identity\Support\PrintableName;
use Modules\Membership\Models\Membership;

/**
 * The PDF engine (DomPDF) cannot shape complex scripts (Arabic, Indic, …) and
 * ships no CJK font. Names in Latin, Greek or Cyrillic print as entered;
 * anything else needs a version in Latin letters before a PDF is made. For a
 * person, staff approve it first (Identity, NameChanges).
 * The /verify page (HTML) always shows the real name.
 */
class CertificateName
{
    /** Degrees after a name. Only after a comma, and MD or MA only in capitals, because "Md" and "Ma" are also names. "PhD" never is one. */
    private const DEGREES = '/(?:,\s*(?:ph\.?\s?d|d\.?\s?phil|(?-i:M\.?D|M\.?A|B\.?A)|m\.?sc|b\.?sc|d\.?sc|mba|m\.?tech|b\.?tech|m\.?phil|ed\.?d|ll\.?[bmd]|mbbs|frcp|frs)\.?|\s+ph\.?\s?d\.?)+$/iu';

    /** The plain name. Titles are not printed, because nobody checked them (PRD 4.4). */
    public static function plain(string $name): string
    {
        $plain = PersonTitle::strip((string) preg_replace(self::DEGREES, '', trim($name)));

        return $plain === '' ? trim($name) : $plain;
    }

    public static function printable(string $name): bool
    {
        return PrintableName::check($name);
    }

    public static function forMembership(Membership $membership): ?string
    {
        $plain = fn (?string $name) => $membership->isIndividual() ? self::plain((string) $name) : trim((string) $name);
        $name = $plain($membership->holderName());
        if (self::printable($name)) {
            return $name;
        }

        $latin = $plain($membership->isIndividual() ? $membership->user?->name_latin : $membership->certificate_name_latin);

        return self::printable($latin) ? $latin : null;
    }
}
