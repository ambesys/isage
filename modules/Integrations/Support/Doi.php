<?php

namespace Modules\Integrations\Support;

/** DOIs are stored bare and in lower case, because they ignore case. */
final class Doi
{
    /** Accepts a bare DOI, "doi:…" or a doi.org address. Null when it is not a DOI. */
    public static function normalise(string $input): ?string
    {
        $input = trim($input);
        if (preg_match('~^https?://(?:dx\.|www\.)?doi\.org/(.+)$~i', $input, $match)) {
            $input = rawurldecode(preg_split('/[?#]/', $match[1])[0]);
        }
        $doi = mb_strtolower((string) preg_replace('/^doi:\s*/i', '', $input));

        return preg_match('~^10\.\d{4,9}(?:\.\d+)*/[^\s\p{C}]{1,170}$~u', $doi) ? $doi : null;
    }

    public static function url(string $doi): string
    {
        return 'https://doi.org/'.str_replace('%2F', '/', rawurlencode($doi));
    }
}
