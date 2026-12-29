<?php

namespace Modules\Identity\Actions;

use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Contracts\SignUpProof;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Events\IndividualRegistered;
use Modules\Identity\Events\SignInAccountChanged;
use Modules\Identity\Google\GoogleClient;
use Modules\Identity\Google\GooglePerson;
use Modules\Identity\Models\SignInAccount;
use Modules\Identity\Models\User;
use Modules\Identity\Services\SignInWays;
use Modules\Platform\Services\Audit;

/** What happens once Google told us who somebody is. */
class GoogleSignIn implements SignUpProof
{
    public const PROVIDER = 'google';

    private const PROVEN = 'google.proven';

    private const MINUTES = 60;

    public function __construct(private readonly GoogleClient $google, private readonly FinishSignIn $finish, private readonly Audit $audit) {}

    public function handle(Request $request, GooglePerson $person): RedirectResponse
    {
        $user = SignInAccount::query()->where('provider', self::PROVIDER)->where('subject', $person->subject)->first()?->user;
        if ($user !== null && $user->status !== AccountStatus::Anonymized) {
            return $this->finish->handle($request, $user);
        }

        $owner = $this->ownerOf($person);
        if ($owner !== null) {
            // Both sides must have proved the address. Otherwise somebody could open an account with
            // another person's address, wait until they come with Google, and then share it with them.
            if (! $person->ownsEmail || ! $owner->hasVerifiedEmail() || $this->accountOf($owner) !== null) {
                return redirect()->route('login')->with('error', 'You already have an account with this e-mail address. Sign in with your password, then connect Google under Settings → Account.');
            }
            $this->connect($owner, $person);

            return $this->finish->handle($request, $owner);
        }

        if (! settings('registration.open')) {
            return redirect()->route('login')->with('error', 'No account here uses '.($person->email ?: 'this Google account').'. If you have an account with another address, sign in with your password and connect Google under Settings → Account. New sign-ups are closed at the moment.');
        }
        $request->session()->put(self::PROVEN, ['person' => get_object_vars($person), 'until' => now()->addMinutes(self::MINUTES)->timestamp]);

        return redirect()->route('register');
    }

    private function ownerOf(GooglePerson $person): ?User
    {
        if ($person->email === '') {
            return null;
        }
        $exact = User::query()->where('email', $person->email)->first();
        if ($exact !== null || ! $person->ownsEmail || ! GooglePerson::isGmail($person->email)) {
            return $exact;
        }

        // Gmail ignores dots: a.name@gmail.com and aname@gmail.com are one mailbox with one owner.
        // The first letter keeps the search inside the index on the address.
        $name = str_replace('.', '', Str::before($person->email, '@'));
        $same = User::query()->where('email', 'like', substr($name, 0, 1).'%')
            ->whereRaw("replace(email, '.', '') in (?, ?)", [$name.'@gmailcom', $name.'@googlemailcom'])
            ->orderBy('id')->get();

        return $same->first(fn (User $user) => $user->hasVerifiedEmail()) ?? $same->first();
    }

    /** @throws ValidationException */
    public function connect(User $user, GooglePerson $person, bool $tell = true): void
    {
        $existing = SignInAccount::query()->where('provider', self::PROVIDER)->where('subject', $person->subject)->first();
        if ($existing?->user_id === $user->id) {
            return;
        }
        if ($existing !== null) {
            throw ValidationException::withMessages(['google' => 'Another member already uses this Google account.']);
        }
        if ($this->accountOf($user) !== null) {
            throw ValidationException::withMessages(['google' => 'Disconnect your current Google account first.']);
        }
        try {
            SignInAccount::query()->create(['user_id' => $user->id, 'provider' => self::PROVIDER, 'subject' => $person->subject]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['google' => 'This Google account was connected a moment ago.']);
        }
        $this->audit->record('user.google_connected', $user, [], $user->id);
        if ($tell) {
            SignInAccountChanged::dispatch($user, self::PROVIDER, true);
        }
    }

    /** @throws ValidationException when it is the member's only way to sign in */
    public function disconnect(User $user): void
    {
        $ended = DB::transaction(function () use ($user): bool {
            app(SignInWays::class)->keepOneBesides($user, self::PROVIDER);

            return (bool) $this->accountOf($user)?->delete();
        });
        if ($ended) {
            $this->audit->record('user.google_disconnected', $user, [], $user->id);
            SignInAccountChanged::dispatch($user, self::PROVIDER, false);
        }
    }

    public function accountOf(User $user): ?SignInAccount
    {
        return SignInAccount::query()->where('provider', self::PROVIDER)->where('user_id', $user->id)->first();
    }

    public function isProven(Request $request): bool
    {
        return $this->proven($request) !== null;
    }

    /** Who this visitor proved to be, for the sign-up form. */
    public function proven(Request $request): ?GooglePerson
    {
        $proven = $request->hasSession() ? $request->session()->get(self::PROVEN) : null;

        return is_array($proven) && $proven['until'] >= now()->timestamp && $this->google->isEnabled() ? new GooglePerson(...$proven['person']) : null;
    }

    /** Runs inside the registration transaction. */
    public function connectNewMember(IndividualRegistered $event): void
    {
        $person = $this->proven(request());
        if ($person === null) {
            return;
        }
        request()->session()->forget(self::PROVEN);

        // Google just confirmed this very address, so no second confirmation by e-mail.
        if ($person->ownsEmail && $person->email === $event->user->email) {
            $event->user->forceFill(['email_verified_at' => now()])->save();
        }
        try {
            $this->connect($event->user, $person, tell: false);
        } catch (ValidationException) {
            // Someone else connected it in the meantime. The account is still created, without it.
        }
    }

    /** After the account is saved: what normally follows the link in the e-mail, such as the membership. */
    public function announceVerified(Registered $event): void
    {
        if ($event->user instanceof User && $event->user->hasVerifiedEmail()) {
            event(new Verified($event->user));
        }
    }
}
