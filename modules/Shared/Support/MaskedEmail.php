<?php

namespace Modules\Shared\Support;

use Illuminate\Support\Str;

/** Enough of an address for its owner to recognise it, and not enough for anybody else to use it. */
class MaskedEmail
{
    public static function of(string $email): string
    {
        $name = Str::beforeLast($email, '@');
        $shown = mb_strlen($name) > 4 ? mb_substr($name, 0, 2).'•••'.mb_substr($name, -1) : mb_substr($name, 0, 1).'•••';

        return $shown.'@'.Str::afterLast($email, '@');
    }
}
