<?php

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Identity\Actions\GoogleSignIn;
use Modules\Identity\Google\GoogleClient;
use Modules\Identity\Google\GoogleUnavailable;
use Modules\Identity\Services\IdentityConfirmation;
use Symfony\Component\HttpFoundation\Response;

/** Sign in or start a new account with Google, and connect it to an existing one. */
class GoogleController
{
    private const STATE = 'google.state';

    private const MINUTES = 10;

    public function __construct(private readonly GoogleClient $google, private readonly GoogleSignIn $signIn, private readonly IdentityConfirmation $confirmation) {}

    /** From the sign-in and sign-up pages. A link, because our security policy does not let forms lead to other sites. */
    public function signIn(Request $request): RedirectResponse
    {
        abort_unless($this->google->isEnabled(), 404);

        return redirect()->away($this->away($request));
    }

    /** From Settings → Account. */
    public function connect(Request $request): Response
    {
        abort_unless($this->google->isEnabled(), 404);

        return Inertia::location($this->away($request));
    }

    /** Instead of typing a password, for members who have none. */
    public function confirm(Request $request): RedirectResponse
    {
        abort_unless($this->google->isEnabled() && ! $request->user()->has_password && $this->signIn->accountOf($request->user()) !== null, 404);

        return redirect()->away($this->away($request, confirm: true));
    }

    private function away(Request $request, bool $confirm = false): string
    {
        [$state, $nonce, $verifier] = [Str::random(40), Str::random(40), Str::random(64)];
        $request->session()->put(self::STATE, compact('state', 'nonce', 'verifier') + ['user' => $request->user()?->id, 'confirm' => $confirm, 'until' => now()->addMinutes(self::MINUTES)->timestamp]);

        return $this->google->signInUrl($state, $nonce, $verifier, route('login.google.callback'));
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless($this->google->isEnabled(), 404);
        $expected = $request->session()->pull(self::STATE);
        $state = $request->query('state');
        // Without this check, someone could connect their own Google account to another member's account.
        if (! is_array($expected) || ! is_string($state) || ! hash_equals($expected['state'], $state) || $expected['user'] !== $request->user()?->id || $expected['until'] < now()->timestamp) {
            return $this->back('error', 'This sign-in at Google is no longer valid. Please start again.');
        }

        $confirming = $expected['confirm'] ?? false;

        $code = $request->query('code');
        if (! is_string($code) || $code === '') {
            $message = 'You did not continue with Google. Nothing has changed.';

            return $confirming ? $this->confirmation->failed($message) : $this->back('error', $message);
        }

        try {
            $person = $this->google->identify($code, $expected['nonce'], $expected['verifier'], route('login.google.callback'));
            if ($request->user() === null) {
                return $this->signIn->handle($request, $person);
            }
            if ($confirming) {
                return $this->signIn->accountOf($request->user())?->subject === $person->subject
                    ? $this->confirmation->passed($request) : $this->confirmation->failed('That is not the Google account you use here. Please choose the other one.');
            }
            $this->signIn->connect($request->user(), $person);
        } catch (GoogleUnavailable $e) {
            Log::warning('Google sign-in failed: '.$e->getMessage());

            $message = 'Google did not confirm who you are. Please try again in a few minutes.';

            return $confirming ? $this->confirmation->failed($message) : $this->back('error', $message);
        } catch (ValidationException $e) {
            return $this->back('error', $e->getMessage());
        }

        return $this->back('success', 'You can now sign in with Google.');
    }

    /** Works while Google sign-in is off. Refused when it is the member's only way to sign in. */
    public function destroy(Request $request): RedirectResponse
    {
        try {
            $this->signIn->disconnect($request->user());
        } catch (ValidationException $e) {
            return $this->back('error', $e->getMessage());
        }

        return $this->back('success', 'Google is disconnected. You can no longer sign in with it.');
    }

    private function back(string $kind, string $message): RedirectResponse
    {
        return (auth()->check() ? redirect()->route('app.settings.account') : redirect()->route('login'))->with($kind, $message);
    }
}
