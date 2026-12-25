<?php

namespace Modules\Shared\Enums;

/**
 * What a public ID identifies. The length alone tells the kinds apart, so a
 * new kind needs a length of its own.
 */
enum PublicIdKind: string
{
    case Organization = 'organization';
    case Person = 'person';
    case Credential = 'credential';

    /** Total length without dashes, including the check character. */
    public function length(): int
    {
        return match ($this) {
            self::Organization => 9,
            self::Person => 12,
            self::Credential => 16,
        };
    }

    /** Characters between dashes when the ID is displayed. */
    public function groupSize(): int
    {
        return $this === self::Organization ? 3 : 4;
    }

    public static function forLength(int $length): ?self
    {
        foreach (self::cases() as $kind) {
            if ($kind->length() === $length) {
                return $kind;
            }
        }

        return null;
    }
}
