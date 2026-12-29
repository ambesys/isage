<?php

namespace Modules\Identity\Services;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;

/**
 * "Is it really you?" before something important. Members with a password type
 * it. The others sign in again with Google or ORCID, shortly before.
 */
class IdentityConfirmation
{
    public const SECONDS = 900;

    public function isRecent(Request $request): bool
    {
        return now()->timestamp - (int) $request->session()->get('auth.password_confirmed_at', 0) <= self::SECONDS;
    }

    /** @return array<string, list<string>> validation rules for the password field */
    public function rules(User $user, string $field = 'password'): array
    {
        return $user->has_password ? [$field => ['required', 'string', 'current_password:web']] : [];
    }

    /** @throws ValidationException */
    public function check(Request $request, User $user, string $field = 'password'): void
    {
        if (! $user->has_password && ! $this->isRecent($request)) {
            throw ValidationException::withMessages([$field => 'Please confirm that it is you first.']);
        }
    }

    public function passed(Request $request): RedirectResponse
    {
        $request->session()->put('auth.password_confirmed_at', now()->timestamp);

        return redirect()->intended(route('app.settings.account'));
    }

    public function failed(string $message): RedirectResponse
    {
        return redirect()->route('password.confirm')->with('error', $message);
    }
}
