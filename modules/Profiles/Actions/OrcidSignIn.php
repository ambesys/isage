<?php

namespace Modules\Profiles\Actions;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Events\IndividualRegistered;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Orcid\OrcidClient;
use Modules\Profiles\Models\ProfileLink;

/**
 * Someone who is not signed in proved their ORCID iD. Only a proven iD opens an
 * account, never one that a member typed. ORCID replaces the password and
 * nothing else: two-factor sign-in still follows. An iD nobody has here is kept
 * for the sign-up form, which stays the only way to get an account.
 */
class OrcidSignIn
{
    private const PROVEN = 'orcid.proven';

    private const MINUTES = 60;

    public function __construct(private readonly OrcidClient $orcid, private readonly OrcidConnection $connection) {}

    public function handle(Request $request, string $orcid): RedirectResponse
    {
        $user = ProfileLink::query()->where('exclusive_key', LinkedIdentifier::exclusiveKey('orcid', $orcid))
            ->where('status', 'verified')->where('source', 'oauth')->first()?->user;

        if ($user === null || $user->status === AccountStatus::Anonymized) {
            if (! settings('registration.open')) {
                return redirect()->route('login')->with('error', "No account is connected to the ORCID iD {$orcid}. If you have an account, sign in with your e-mail address and connect ORCID under Profile → Identifiers. New sign-ups are closed at the moment.");
            }
            $request->session()->put(self::PROVEN, ['orcid' => $orcid, 'until' => now()->addMinutes(self::MINUTES)->timestamp]);

            return redirect()->route('register');
        }

        if ($user->hasConfirmedTwoFactor()) {
            // The same hand-over as Fortify's own after a correct password.
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended('/app');
    }

    /** The iD this visitor proved, for the sign-up form. */
    public function proven(Request $request): ?string
    {
        $proven = $request->hasSession() ? $request->session()->get(self::PROVEN) : null;

        return is_array($proven) && $proven['until'] >= now()->timestamp && $this->orcid->isEnabled() ? $proven['orcid'] : null;
    }

    /** Runs inside the registration transaction, after the profile is created. */
    public function connectNewMember(IndividualRegistered $event): void
    {
        $orcid = $this->proven(request());
        if ($orcid === null) {
            return;
        }
        request()->session()->forget(self::PROVEN);

        try {
            $this->connection->connect($event->user, $orcid);
        } catch (ValidationException) {
            // Someone else connected it in the meantime. The account is still created, without it.
        }
    }
}
