<?php

namespace Modules\Shared\Support;

use Illuminate\Http\Request;
use Symfony\Component\Intl\Countries;

/**
 * Cloudflare's country guess, used only to pre-select a form field and never
 * stored. Unknown (XX), Tor (T1) and anything unexpected give null.
 */
final class VisitorCountry
{
    public static function guess(Request $request): ?string
    {
        $code = strtoupper((string) $request->header('CF-IPCountry'));

        return in_array($code, Countries::getCountryCodes(), true) ? $code : null;
    }
}
