<?php

namespace App\Actions\Fortify;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;
use Modules\Identity\Models\User;
use Modules\Identity\Rules\PasswordRules;
use Modules\Identity\Services\IdentityConfirmation;

class UpdateUserPassword implements UpdatesUserPasswords
{
    public function __construct(private readonly IdentityConfirmation $confirmation) {}

    /**
     * Validate and update the user's password.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {
        $this->confirmation->check(request(), $user, 'current_password');
        Validator::make($input, [
            ...$this->confirmation->rules($user, 'current_password'),
            'password' => PasswordRules::rules(),
        ], [
            'current_password.current_password' => __('The provided password does not match your current password.'),
        ])->validateWithBag('updatePassword');

        $user->forceFill([
            'password' => Hash::make($input['password']),
            'has_password' => true,
        ])->save();
    }
}
