<?php

namespace Modules\Integrations\Support;

use InvalidArgumentException;

/**
 * Check digits of scholarly identifiers. A valid check digit catches typing
 * mistakes. It does not show that the ID exists or whose it is.
 */
final class CheckDigits
{
    public static function valid(string $method, string $value): bool
    {
        return match ($method) {
            'orcid', 'isni' => self::mod11Radix2(self::bare($value)),
            'issn' => self::issn(self::bare($value)),
            'ror' => self::ror(strtolower($value)),
            'lei' => self::lei(self::bare($value)),
            default => throw new InvalidArgumentException("Unknown check-digit method [{$method}]."),
        };
    }

    /** ISO 7064 MOD 11-2 over 15 digits and a check character (ORCID, ISNI). */
    private static function mod11Radix2(string $id): bool
    {
        if (! preg_match('/^\d{15}[\dX]$/', $id)) {
            return false;
        }

        $total = 0;
        foreach (str_split(substr($id, 0, 15)) as $digit) {
            $total = ($total + (int) $digit) * 2;
        }
        $check = (12 - $total % 11) % 11;

        return $id[15] === ($check === 10 ? 'X' : (string) $check);
    }

    /** Eight digits, weighted 8 to 2, MOD 11 (ISO 3297). */
    private static function issn(string $id): bool
    {
        if (! preg_match('/^\d{7}[\dX]$/', $id)) {
            return false;
        }

        $total = $id[7] === 'X' ? 10 : (int) $id[7];
        foreach (str_split(substr($id, 0, 7)) as $i => $digit) {
            $total += (int) $digit * (8 - $i);
        }

        return $total % 11 === 0;
    }

    /** Six Crockford Base32 characters after a zero, then two ISO 7064 MOD 97-10 digits. */
    private static function ror(string $id): bool
    {
        if (! preg_match('/^0[0-9a-hj-km-np-tv-z]{6}\d{2}$/', $id)) {
            return false;
        }

        $number = 0;
        foreach (str_split(substr($id, 0, 7)) as $character) {
            $number = $number * 32 + (int) strpos('0123456789abcdefghjkmnpqrstvwxyz', $character);
        }

        return (int) substr($id, 7) === 98 - ($number * 100) % 97;
    }

    /** Letters count as 10 to 35; the whole number is 1 modulo 97 (ISO 17442). */
    private static function lei(string $id): bool
    {
        if (! preg_match('/^[A-Z0-9]{18}\d{2}$/', $id)) {
            return false;
        }

        $rest = 0;
        foreach (str_split($id) as $character) {
            $value = ctype_digit($character) ? (int) $character : ord($character) - 55;
            $rest = ($rest * ($value > 9 ? 100 : 10) + $value) % 97;
        }

        return $rest === 1;
    }

    private static function bare(string $value): string
    {
        return (string) preg_replace('/[^0-9A-Z]/', '', strtoupper($value));
    }
}
