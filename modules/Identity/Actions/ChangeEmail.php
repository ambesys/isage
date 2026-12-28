<?php

namespace Modules\Identity\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Events\EmailChanged;
use Modules\Identity\Events\EmailChangeRequested;
use Modules\Identity\Events\EmailChangeUndone;
use Modules\Identity\Models\EmailChange;
use Modules\Identity\Models\SignInAccount;
use Modules\Identity\Models\User;
use Modules\Platform\Services\Audit;

/**
 * Changes the address a member signs in with: password and code first, then a
 * link sent to the new address. The old address gets a link that stops the
 * change and secures the account, for a week.
 */
class ChangeEmail
{
    public const LINK_HOURS = 24;

    public const UNDO_DAYS = 7;

    private const PER_DAY = 5;

    /** Mails one address can get, whoever asks for them. */
    private const PER_ADDRESS_A_DAY = 3;

    public function __construct(private readonly Audit $audit, private readonly TwoFactorAuthenticationProvider $twoFactor) {}

    /** The password is checked by the form. */
    public function request(User $user, string $email, ?string $code): EmailChange
    {
        $email = mb_strtolower(trim($email));
        if ($email === mb_strtolower($user->email)) {
            $this->fail('email', 'This is already your address.');
        }
        if (EmailChange::query()->where('user_id', $user->id)->where('status', 'confirmed')->where('undo_until', '>', now())->exists()) {
            $this->fail('email', 'You changed your address less than '.self::UNDO_DAYS.' days ago. Please wait, or contact us.');
        }
        $today = fn () => EmailChange::query()->where('created_at', '>', now()->subDay());
        if ($today()->where('user_id', $user->id)->count() >= self::PER_DAY || $today()->where('new_email', $email)->count() >= self::PER_ADDRESS_A_DAY) {
            $this->fail('email', 'Too many attempts. Please try again tomorrow.');
        }
        // Last, because a code works only once.
        $this->checkCode($user, trim((string) $code));

        $change = DB::transaction(function () use ($user, $email): EmailChange {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $this->withdrawWaiting($user);
            $change = EmailChange::query()->create([
                'user_id' => $user->id, 'old_email' => $user->email, 'new_email' => $email, 'status' => 'pending',
                'expires_at' => now()->addHours(self::LINK_HOURS), 'undo_until' => now()->addDays(self::UNDO_DAYS),
            ]);
            $this->audit->record('user.email_change_requested', $user, [], $user->id);

            return $change;
        });
        // The member gets the same answer either way, so that nobody can find out who has an account.
        EmailChangeRequested::dispatch($change, $this->isTaken($email, $user));

        return $change;
    }

    public function withdraw(User $user): void
    {
        if ($this->withdrawWaiting($user) > 0) {
            $this->audit->record('user.email_change_withdrawn', $user, [], $user->id);
        }
    }

    /** The link in the mail to the new address, opened by the member while signed in. */
    public function confirm(User $user, EmailChange $change): void
    {
        try {
            DB::transaction(function () use ($user, $change): void {
                $user = User::query()->lockForUpdate()->findOrFail($user->id);
                $change->refresh();
                if ($change->user_id !== $user->id || ! $change->isWaiting() || $change->old_email !== $user->email) {
                    $this->fail('email', 'This link no longer works. Please start again under Settings → Account.');
                }
                if ($this->isTaken($change->new_email, $user)) {
                    $this->refuseTaken();
                }
                $user->forceFill(['email' => $change->new_email, 'email_verified_at' => now()])->save();
                $change->update(['status' => 'confirmed', 'confirmed_at' => now(), 'undo_until' => now()->addDays(self::UNDO_DAYS)]);
                $this->forgetResetLinks($change);
                $this->audit->record('user.email_changed', $user, [], $user->id);
                EmailChanged::dispatch($user, $change);
            });
        } catch (UniqueConstraintViolationException) {
            $this->refuseTaken(); // somebody signed up with it at the same moment
        }
        $user->refresh();
    }

    /**
     * "This wasn't me", from the old address. Whoever asked for the change knew
     * the password, so the password and every other way in stop working.
     */
    public function undo(EmailChange $change): bool
    {
        $restored = DB::transaction(function () use ($change): ?bool {
            $user = User::query()->lockForUpdate()->find($change->user_id);
            $change->refresh();
            if ($user === null || $user->status === AccountStatus::Anonymized || ! $change->canBeUndone()) {
                return null;
            }

            $restore = $change->status === 'confirmed' && $user->email === $change->new_email;
            $user->forceFill([
                'email' => $restore ? $change->old_email : $user->email,
                'password' => Hash::make(Str::random(64)), // also ends every session, see bootstrap/app.php
                'remember_token' => Str::random(60),
            ]);
            // Two-factor from before the change stays. Anything later may belong to the other person and would lock the member out.
            if ($user->two_factor_secret !== null && ($user->two_factor_confirmed_at === null || $user->two_factor_confirmed_at->gte($change->created_at))) {
                $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);
            }
            $user->save();

            SignInAccount::query()->where('user_id', $user->id)->delete();
            $this->withdrawWaiting($user);
            // Other links about this account end too: the person may have asked more than once.
            EmailChange::query()->where('user_id', $user->id)->whereNull('undone_at')->update(['undone_at' => now()]);
            $change->update(['status' => 'undone']);
            $this->forgetResetLinks($change);
            $this->audit->record('user.email_change_undone', $user, ['restored' => $restore], null, 'system');
            EmailChangeUndone::dispatch($user, $change, $restore);

            return $restore;
        });

        if ($restored === null) {
            return false;
        }
        Password::broker()->sendResetLink(['email' => $change->old_email]);

        return true;
    }

    private function checkCode(User $user, string $code): void
    {
        if (! $user->hasConfirmedTwoFactor()) {
            return;
        }
        if ($code !== '' && $this->twoFactor->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $code)) {
            return;
        }
        foreach ($user->recoveryCodes() as $recovery) {
            if ($code !== '' && hash_equals($recovery, $code)) {
                $user->replaceRecoveryCode($recovery);

                return;
            }
        }
        $this->fail('code', 'Enter a current code from your authenticator app, or a recovery code.');
    }

    private function withdrawWaiting(User $user): int
    {
        return EmailChange::query()->where('user_id', $user->id)->where('status', 'pending')->update(['status' => 'cancelled']);
    }

    private function isTaken(string $email, User $user): bool
    {
        return User::query()->withTrashed()->where('email', $email)->whereKeyNot($user->id)->exists() || EmailChange::reserves($email, $user->id);
    }

    private function forgetResetLinks(EmailChange $change): void
    {
        DB::table('password_reset_tokens')->whereIn('email', [$change->old_email, $change->new_email])->delete();
    }

    private function refuseTaken(): never
    {
        $this->fail('email', 'This address cannot be used, because another account has it.');
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
