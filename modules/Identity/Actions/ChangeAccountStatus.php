<?php

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Events\AccountStatusChanged;
use Modules\Identity\Models\User;
use Modules\Platform\Services\Audit;

/**
 * Suspend / restore an account. A reason is mandatory and every change is audited.
 */
class ChangeAccountStatus
{
    public function __construct(private readonly Audit $audit) {}

    public function handle(User $user, AccountStatus $to, string $reason, User $actor): void
    {
        if ($user->is($actor)) {
            throw ValidationException::withMessages(['status' => 'You cannot change the status of your own account.']);
        }

        if ($user->hasRole('super_admin') && ! $actor->hasRole('super_admin')) {
            throw ValidationException::withMessages(['status' => 'Only a Super Administrator can change this account.']);
        }

        $from = $user->status;
        if ($from === $to) {
            return;
        }

        DB::transaction(function () use ($user, $to, $from, $reason, $actor) {
            $user->forceFill(['status' => $to])->save();

            $this->audit->record('user.status_changed', $user, [
                'from' => $from->value,
                'to' => $to->value,
                'reason' => $reason,
            ], $actor->id, 'admin');
        });

        AccountStatusChanged::dispatch($user, $from, $to);
    }
}
