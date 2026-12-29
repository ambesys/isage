<?php

namespace Modules\Identity\Services;

use Illuminate\Validation\ValidationException;
use Modules\Identity\Actions\GoogleSignIn;
use Modules\Identity\Contracts\SignInMethod;
use Modules\Identity\Google\GoogleClient;
use Modules\Identity\Models\User;

/** How a member can sign in besides the password. Somebody without a password always keeps at least one way. */
class SignInWays
{
    public function __construct(private readonly GoogleClient $google, private readonly GoogleSignIn $googleSignIn) {}

    /** @return array<string, array<string, mixed>> */
    public function all(User $user): array
    {
        $ways = ['google' => ['enabled' => $this->google->isEnabled(), 'connected_at' => $this->googleSignIn->accountOf($user)?->created_at->isoFormat('D MMMM YYYY')]];
        foreach (app()->tagged('sign-in-methods') as $method) {
            /** @var SignInMethod $method */
            $ways[$method->key()] = $method->status($user);
        }

        return $ways;
    }

    /** @return list<string> connected, and switched on for the site */
    public function usable(User $user): array
    {
        return array_keys(array_filter($this->all($user), fn (array $way) => $way['enabled'] && $way['connected_at'] !== null));
    }

    /**
     * Call it inside the transaction that ends a connection. The lock stops two
     * connections from being ended at the same moment.
     *
     * @throws ValidationException
     */
    public function keepOneBesides(User $user, string $way): void
    {
        $locked = User::query()->lockForUpdate()->findOrFail($user->id);
        if (! $locked->has_password && array_diff($this->usable($locked), [$way]) === []) {
            throw ValidationException::withMessages([$way => 'This is your only way to sign in. Set a password under Settings → Account first.']);
        }
    }
}
