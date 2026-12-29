<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Identity\Services\IdentityConfirmation;
use Modules\Integrations\Orcid\OrcidClient;
use Modules\Integrations\Orcid\OrcidUnavailable;
use Modules\Profiles\Actions\OrcidConnection;
use Modules\Profiles\Actions\OrcidSignIn;
use Symfony\Component\HttpFoundation\Response;

/** Connect and disconnect an ORCID iD, and sign in or start a new account with one. Not reachable while ORCID is off (D8). */
class OrcidController
{
    private const STATE = 'orcid.state';

    private const MINUTES = 10;

    public function __construct(private readonly OrcidClient $orcid, private readonly OrcidConnection $connection, private readonly OrcidSignIn $signIn, private readonly IdentityConfirmation $confirmation) {}

    public function start(Request $request): Response
    {
        abort_unless($this->orcid->isEnabled(), 404);

        return Inertia::location($this->away($request));
    }

    /** From the sign-in and sign-up pages. A link, because our security policy does not let forms lead to other sites. */
    public function signIn(Request $request): RedirectResponse
    {
        abort_unless($this->orcid->isEnabled(), 404);

        return redirect()->away($this->away($request));
    }

    /** Instead of typing a password, for members who have none. */
    public function confirm(Request $request): RedirectResponse
    {
        abort_unless($this->orcid->isEnabled() && ! $request->user()->has_password && $this->connection->provenBy($request->user()) !== null, 404);

        return redirect()->away($this->away($request, confirm: true));
    }

    private function away(Request $request, bool $confirm = false): string
    {
        $state = Str::random(40);
        $request->session()->put(self::STATE, ['value' => $state, 'user' => $request->user()?->id, 'confirm' => $confirm, 'until' => now()->addMinutes(self::MINUTES)->timestamp]);

        return $this->orcid->signInUrl($state, route('app.orcid.callback'));
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless($this->orcid->isEnabled(), 404);
        $expected = $request->session()->pull(self::STATE);
        $state = $request->query('state');
        // Without this check, someone could connect their own iD to another member's account.
        if (! is_array($expected) || ! is_string($state) || ! hash_equals($expected['value'], $state) || $expected['user'] !== $request->user()?->id || $expected['until'] < now()->timestamp) {
            return $this->back('error', 'This sign-in at ORCID is no longer valid. Please start again.');
        }

        $confirming = $expected['confirm'] ?? false;

        $code = $request->query('code');
        if (! is_string($code) || $code === '') {
            return $confirming ? $this->confirmation->failed('You did not continue with ORCID. Nothing has changed.') : $this->back('error', 'You did not connect ORCID. Nothing has changed.');
        }

        try {
            $orcid = $this->orcid->identify($code, route('app.orcid.callback'));
            if ($request->user() === null) {
                return $this->signIn->handle($request, $orcid);
            }
            if ($confirming) {
                return $this->connection->provenBy($request->user())?->value === $orcid
                    ? $this->confirmation->passed($request) : $this->confirmation->failed('That is not the ORCID iD you use here. Please sign in to the other one.');
            }
            $this->connection->connect($request->user(), $orcid);
        } catch (OrcidUnavailable $e) {
            Log::warning('ORCID sign-in failed: '.$e->getMessage());

            $message = 'ORCID did not confirm your iD. Please try again in a few minutes.';

            return $confirming ? $this->confirmation->failed($message) : $this->back('error', $message);
        } catch (ValidationException $e) {
            return $this->back('error', $e->getMessage());
        }

        return $this->back('success', 'Your ORCID iD is connected. It is on your profile, and you can now sign in with it.');
    }

    /** Works while ORCID is off, so nobody is stuck with a connection. Refused when it is the member's only way to sign in. */
    public function destroy(Request $request): RedirectResponse
    {
        $keep = (bool) $request->validate(['keep' => ['required', 'boolean']])['keep'];
        try {
            $this->connection->disconnect($request->user(), $keep);
        } catch (ValidationException $e) {
            return $this->back('error', $e->getMessage());
        }

        return $this->back('success', $keep ? 'ORCID is disconnected. Your iD stays on your profile as self-reported.' : 'ORCID is disconnected, and your iD is removed from your profile.');
    }

    private function back(string $kind, string $message): RedirectResponse
    {
        return (auth()->check() ? redirect()->route('app.settings.account') : redirect()->route('login'))->with($kind, $message);
    }
}
