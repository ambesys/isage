<?php

namespace Modules\Membership\Services;

use Modules\Identity\Support\PersonTitle;
use Modules\Identity\Support\PrintableName;
use Modules\Membership\Models\Membership;
use Modules\Shared\Contracts\CheckedTitles;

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

    /** The plain name. A title that was typed into it is not printed, because nobody checked it (PRD 4.4). */
    public static function plain(string $name): string
    {
        $plain = PersonTitle::strip((string) preg_replace(self::DEGREES, '', trim($name)));

        return $plain === '' ? trim($name) : $plain;
    }

    public static function printable(string $name): bool
    {
        return PrintableName::check($name);
    }

    /** What the certificate and the card print: the name, after the title if we checked that and the member wants it. */
    public static function forMembership(Membership $membership): ?string
    {
        $name = self::withoutTitle($membership);

        return $name === null ? null : trim(self::title($membership).' '.$name);
    }

    /** The name printed on a certificate, for /verify. A title goes as soon as its check ends, not when the PDF is made again. */
    public static function stillTrue(string $printed, Membership $membership): string
    {
        $plain = $membership->isIndividual() ? PersonTitle::strip($printed) : $printed;

        return $plain === $printed || $printed === self::title($membership).' '.$plain ? $printed : $plain;
    }

    /** The same name in its own script, for pages. */
    public static function onPages(Membership $membership): string
    {
        $title = self::title($membership);

        return $title === null ? $membership->holderName() : $title.' '.self::plain($membership->holderName());
    }

    /** Checked, whether or not the member wants it shown. */
    public static function checkedTitle(Membership $membership): ?string
    {
        return $membership->user_id !== null ? app(CheckedTitles::class)->for($membership->user_id) : null;
    }

    private static function title(Membership $membership): ?string
    {
        return $membership->show_title ? self::checkedTitle($membership) : null;
    }

    public static function withoutTitle(Membership $membership): ?string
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
