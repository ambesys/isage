<?php

namespace Modules\Identity\Actions;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Identity\Models\User;

/** After someone proved who they are without a password. It replaces the password and nothing else. */
class FinishSignIn
{
    public function handle(Request $request, User $user): RedirectResponse
    {
        if ($user->hasConfirmedTwoFactor()) {
            // The same hand-over as Fortify's own after a correct password.
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended('/app');
    }
}
