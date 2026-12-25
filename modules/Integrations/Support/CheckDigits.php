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
            'orcid' => self::mod11Radix2((string) preg_replace('/[^0-9X]/', '', strtoupper($value))),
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
}
