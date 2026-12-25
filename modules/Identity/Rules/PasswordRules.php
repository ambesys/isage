<?php

namespace Modules\Identity\Rules;

use Illuminate\Validation\Rules\Password;

final class PasswordRules
{
    /** @return array<int, mixed> */
    public static function rules(): array
    {
        $password = Password::min(10)->letters()->numbers();

        // Breached-password check needs network access; enforced in production only.
        if (app()->isProduction()) {
            $password = $password->uncompromised();
        }

        return ['required', 'string', $password, 'confirmed'];
    }
}
