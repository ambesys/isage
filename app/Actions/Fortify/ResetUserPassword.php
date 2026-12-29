<?php

namespace App\Actions\Fortify;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Modules\Identity\Models\User;
use Modules\Identity\Rules\PasswordRules;

class ResetUserPassword implements ResetsUserPasswords
{
    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => PasswordRules::rules(),
        ])->validate();

        $user->forceFill([
            'password' => Hash::make($input['password']),
            'has_password' => true,
        ])->save();
    }
}
