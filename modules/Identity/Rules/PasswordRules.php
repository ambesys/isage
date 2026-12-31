<?php

namespace Modules\Identity\Rules;

use Illuminate\Validation\Rules\Password;

final class PasswordRules
{
    /** @return array<int, mixed> typed twice, unless the form can show the password */
    public static function rules(bool $twice = true): array
    {
        $password = Password::min(10)->letters()->numbers();

        // Breached-password check needs network access; enforced in production only.
        if (app()->isProduction()) {
            $password = $password->uncompromised();
        }

        return ['required', 'string', $password, ...($twice ? ['confirmed'] : [])];
    }
}
