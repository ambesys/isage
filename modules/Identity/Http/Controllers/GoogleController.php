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
use Symfony\Component\HttpFoundation\Response;

/** Sign in or start a new account with Google, and connect it to an existing one. */
class GoogleController
{
    private const STATE = 'google.state';

    private const MINUTES = 10;

    public function __construct(private readonly GoogleClient $google, private readonly GoogleSignIn $signIn) {}

    /** From the sign-in and sign-up pages. A link, because our security policy does not let forms lead to other sites. */
    public function signIn(Request $request): RedirectResponse
    {
        abort_unless($this->google->isEnabled(), 404);

        return redirect()->away($this->away($request));
    }

    /** From Settings → Security. */
    public function connect(Request $request): Response
    {
        abort_unless($this->google->isEnabled(), 404);

        return Inertia::location($this->away($request));
    }

    private function away(Request $request): string
    {
        [$state, $nonce, $verifier] = [Str::random(40), Str::random(40), Str::random(64)];
        $request->session()->put(self::STATE, compact('state', 'nonce', 'verifier') + ['user' => $request->user()?->id, 'until' => now()->addMinutes(self::MINUTES)->timestamp]);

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

        $code = $request->query('code');
        if (! is_string($code) || $code === '') {
            return $this->back('error', 'You did not continue with Google. Nothing has changed.');
        }

        try {
            $person = $this->google->identify($code, $expected['nonce'], $expected['verifier'], route('login.google.callback'));
            if ($request->user() === null) {
                return $this->signIn->handle($request, $person);
            }
            $this->signIn->connect($request->user(), $person);
        } catch (GoogleUnavailable $e) {
            Log::warning('Google sign-in failed: '.$e->getMessage());

            return $this->back('error', 'Google did not confirm who you are. Please try again in a few minutes.');
        } catch (ValidationException $e) {
            return $this->back('error', $e->getMessage());
        }

        return $this->back('success', 'You can now sign in with Google.');
    }

    /** Works while Google sign-in is off. Nobody is locked out: every account has a password. */
    public function destroy(Request $request): RedirectResponse
    {
        $this->signIn->disconnect($request->user());

        return $this->back('success', 'Google is disconnected. Sign in with your e-mail address and password from now on.');
    }

    private function back(string $kind, string $message): RedirectResponse
    {
        return (auth()->check() ? redirect()->route('app.settings.security') : redirect()->route('login'))->with($kind, $message);
    }
}
