<?php

namespace Modules\Search\Support;

/** World regions, worked out from a country (config/regions.php). */
final class Regions
{
    public static function of(?string $country): ?string
    {
        foreach ($country === null ? [] : config('regions') as $code => $region) {
            if (in_array($country, $region['countries'], true)) {
                return $code;
            }
        }

        return null;
    }

    /** @return array<string, string> code => name */
    public static function names(): array
    {
        return array_map(fn (array $region) => $region['name'], config('regions'));
    }
}
