<?php

namespace Modules\Shared\Support;

use InvalidArgumentException;
use Modules\Shared\Enums\PublicIdKind;

/**
 * Format of public IDs (D3): Crockford Base32, stored in uppercase without
 * dashes. The last character is a Luhn mod 32 check. It catches every
 * single-character error and every swap of neighbouring characters except
 * 0 and Z, which is a known and accepted gap of the algorithm.
 */
final class PublicId
{
    /** Every character an ID may contain, and the base of the check. */
    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /**
     * The characters new IDs are drawn from: no 0 or 1, and no B, S or Z, which
     * people read as 8, 5 and 2. IDs issued before format 3 may contain them
     * and stay valid.
     */
    public const CLEAR = '23456789ACDEFGHJKMNPQRTVWXY';

    /** Bump when the format changes. Issued IDs never change. */
    public const FORMAT_VERSION = 3;

    /** Uppercase, no spaces or dashes; O reads as 0, I and L as 1. */
    public static function normalise(string $input): string
    {
        $value = preg_replace('/[\s\p{Pd}\x{2212}\x{200B}\x{FEFF}]+/u', '', $input) ?? '';

        return strtr(mb_strtoupper($value), ['O' => '0', 'I' => '1', 'L' => '1']);
    }

    /** The kind of a normalised ID, or null when it cannot be one of ours. */
    public static function kindOf(string $id): ?PublicIdKind
    {
        $kind = PublicIdKind::forLength(strlen($id));

        if ($kind === null || strspn($id, self::ALPHABET) !== strlen($id) || ! self::wellFormed($kind, $id)) {
            return null;
        }

        return self::checkCharacter(substr($id, 0, -1)) === $id[-1] ? $kind : null;
    }

    /**
     * At least 2 letters and 2 digits. Person IDs never start with 0, because
     * every ROR ID does and is also 9 characters long. ISSNs and ORCID iDs
     * cannot collide with organization and credential IDs of the same length:
     * they contain at most one letter (X).
     */
    public static function wellFormed(PublicIdKind $kind, string $id): bool
    {
        $digits = strlen((string) preg_replace('/\D/', '', $id));

        return $digits >= 2 && strlen($id) - $digits >= 2
            && ! ($kind === PublicIdKind::Person && $id[0] === '0');
    }

    public static function checkCharacter(string $body): string
    {
        $base = strlen(self::ALPHABET);
        $factor = 2;
        $sum = 0;

        for ($i = strlen($body) - 1; $i >= 0; $i--) {
            $value = strpos(self::ALPHABET, $body[$i]);
            if ($value === false) {
                throw new InvalidArgumentException('Character outside the public ID alphabet.');
            }
            $product = $factor * $value;
            $sum += intdiv($product, $base) + $product % $base;
            $factor = 3 - $factor;
        }

        return self::ALPHABET[($base - $sum % $base) % $base];
    }

    /** Grouped for people to read: person 3-3-3, organization 4-4, credential 4-4-4-4. */
    public static function display(string $id): string
    {
        $kind = PublicIdKind::forLength(strlen($id));

        return $kind === null ? $id : implode('-', str_split($id, $kind->groupSize()));
    }

    /** "ror", "orcid" or "issn" when a normalised value has the shape of one of those. */
    public static function lookalike(string $id): ?string
    {
        return match (1) {
            preg_match('/^0[0-9A-HJKMNP-TV-Z]{6}\d{2}$/', $id) => 'ror',
            preg_match('/^\d{15}[\dX]$/', $id) => 'orcid',
            preg_match('/^\d{7}[\dX]$/', $id) => 'issn',
            default => null,
        };
    }
}
