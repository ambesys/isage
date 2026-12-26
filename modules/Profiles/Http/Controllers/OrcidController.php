<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Integrations\Orcid\OrcidClient;
use Modules\Integrations\Orcid\OrcidUnavailable;
use Modules\Profiles\Actions\OrcidConnection;
use Symfony\Component\HttpFoundation\Response;

/** Connect and disconnect an ORCID iD. Not reachable while ORCID is off (D8). */
class OrcidController
{
    private const STATE = 'orcid.state';

    private const MINUTES = 10;

    public function __construct(private readonly OrcidClient $orcid, private readonly OrcidConnection $connection) {}

    public function start(Request $request): Response
    {
        abort_unless($this->orcid->isEnabled(), 404);
        $state = Str::random(40);
        $request->session()->put(self::STATE, ['value' => $state, 'user' => $request->user()->id, 'until' => now()->addMinutes(self::MINUTES)->timestamp]);

        return Inertia::location($this->orcid->signInUrl($state, route('app.orcid.callback')));
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless($this->orcid->isEnabled(), 404);
        $expected = $request->session()->pull(self::STATE);
        $state = $request->query('state');
        // Without this check, someone could connect their own iD to another member's account.
        if (! is_array($expected) || ! is_string($state) || ! hash_equals($expected['value'], $state) || $expected['user'] !== $request->user()->id || $expected['until'] < now()->timestamp) {
            return $this->back('error', 'This sign-in at ORCID is no longer valid. Please start again.');
        }

        $code = $request->query('code');
        if (! is_string($code) || $code === '') {
            return $this->back('error', 'You did not connect ORCID. Nothing has changed.');
        }

        try {
            $this->connection->connect($request->user(), $this->orcid->identify($code, route('app.orcid.callback')));
        } catch (OrcidUnavailable $e) {
            Log::warning('ORCID sign-in failed: '.$e->getMessage());

            return $this->back('error', 'ORCID did not confirm your iD. Please try again in a few minutes.');
        } catch (ValidationException $e) {
            return $this->back('error', $e->getMessage());
        }

        return $this->back('success', 'Your ORCID iD is connected.');
    }

    /** Works while ORCID is off, so nobody is stuck with a connection. */
    public function destroy(Request $request): RedirectResponse
    {
        $keep = (bool) $request->validate(['keep' => ['required', 'boolean']])['keep'];
        $this->connection->disconnect($request->user(), $keep);

        return $this->back('success', $keep ? 'ORCID is disconnected. Your iD stays on your profile as self-reported.' : 'ORCID is disconnected, and your iD is removed from your profile.');
    }

    private function back(string $kind, string $message): RedirectResponse
    {
        return redirect()->route('app.profile.section', 'links')->with($kind, $message);
    }
}
