<?php

namespace Modules\Identity\Support;

/** The PDF engine draws Latin, Greek and Cyrillic letters. It cannot join Arabic or Indic ones and has no Chinese, Japanese or Korean font. */
class PrintableName
{
    public static function check(string $name): bool
    {
        return $name !== '' && preg_match('/^[\p{Latin}\p{Greek}\p{Cyrillic}\p{Common}\p{Inherited}]+$/u', $name) === 1;
    }

    /** At least one Latin letter, and no letters of another script. */
    public static function latin(string $name): bool
    {
        return preg_match('/^[\p{Latin}\p{Common}\p{Inherited}]+$/u', $name) === 1 && preg_match('/\p{Latin}/u', $name) === 1;
    }
}
