<?php

namespace Modules\Profiles\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/** Phone numbers are stored in the international form E.164 (+31612345678) and shown with spaces. */
final class PhoneNumber
{
    /** @param ?string $country used when the number has no country code */
    public static function normalise(string $input, ?string $country): ?string
    {
        return self::format($input, $country, PhoneNumberFormat::E164);
    }

    /** Numbers saved before this check existed are shown as they were typed. */
    public static function display(string $stored): string
    {
        return self::format($stored, null, PhoneNumberFormat::INTERNATIONAL) ?? $stored;
    }

    private static function format(string $input, ?string $country, PhoneNumberFormat $format): ?string
    {
        $util = PhoneNumberUtil::getInstance();
        try {
            $number = $util->parse($input, $country);
        } catch (NumberParseException) {
            return null;
        }

        return $util->isValidNumber($number) ? $util->format($number, $format) : null;
    }
}
