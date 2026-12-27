<?php

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Events\DataRequestUpdated;
use Modules\Identity\Models\AccountDeletionRequest;
use Modules\Identity\Models\User;
use Modules\Identity\Services\IdentityPersonalData;
use Modules\Platform\Services\Audit;
use Modules\Shared\Contracts\PersonalDataContributor;

/**
 * Request → cooling-off (cancelable) → anonymise. Every module removes its own
 * data through PersonalDataContributor; the membership is closed but its number
 * stays reserved forever.
 */
class AccountDeletion
{
    public function __construct(private readonly Audit $audit, private readonly IdentityPersonalData $identity) {}

    /** With $staff: a Super Administrator schedules it. The member is told why and can cancel, like any deletion. */
    public function request(User $user, ?string $reason, ?User $staff = null): AccountDeletionRequest
    {
        $request = DB::transaction(function () use ($user, $reason, $staff) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($user->isStaff()) {
                throw ValidationException::withMessages(['password' => $staff
                    ? 'Remove the staff roles first, on the member’s own page.'
                    : 'Staff accounts cannot be deleted while they hold staff roles. Ask a Super Administrator to remove your roles first.']);
            }
            if (AccountDeletionRequest::query()->where('user_id', $user->id)->where('status', 'cooling_off')->exists()) {
                throw ValidationException::withMessages(['password' => 'A deletion request is already scheduled.']);
            }
            if ($staff !== null && ! in_array($user->status, [AccountStatus::Active, AccountStatus::Suspended], true)) {
                throw ValidationException::withMessages(['status' => 'This account cannot be deleted in its current status.']);
            }
            $request = AccountDeletionRequest::query()->create([
                'user_id' => $user->id, 'reason' => $reason, 'status' => 'cooling_off', 'status_before' => $user->status,
                'scheduled_for' => now()->addDays((int) settings('privacy.deletion_cooling_off_days')),
            ]);
            $user->forceFill(['status' => AccountStatus::PendingDeletion])->save();
            $this->audit->record('user.deletion_requested', $user, ['scheduled_for' => $request->scheduled_for->toIso8601String()] + ($staff ? ['reason' => $reason] : []), ($staff ?? $user)->id, $staff ? 'admin' : null);

            return $request;
        });

        DataRequestUpdated::dispatch('deletion_scheduled', $user, ['scheduled_for' => $request->scheduled_for->toDayDateTimeString(), 'staff_reason' => $staff ? $reason : null]);

        return $request;
    }

    /** The account goes back to what it was: a suspended account stays suspended. */
    public function cancel(User $user, ?User $staff = null): void
    {
        $request = AccountDeletionRequest::query()->where('user_id', $user->id)->where('status', 'cooling_off')->first();
        if ($request === null && $staff !== null) {
            throw ValidationException::withMessages(['status' => 'No deletion is scheduled for this account.']);
        }
        abort_unless($request !== null, 404);

        DB::transaction(function () use ($user, $request, $staff) {
            $request->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
            if ($user->status === AccountStatus::PendingDeletion) {
                $user->forceFill(['status' => $request->status_before])->save();
            }
            $this->audit->record('user.deletion_cancelled', $user, [], ($staff ?? $user)->id, $staff ? 'admin' : null);
        });

        DataRequestUpdated::dispatch('deletion_cancelled', $user);
    }

    /** Runs from the scheduler once the cooling-off period has passed. */
    public function complete(AccountDeletionRequest $request): void
    {
        $user = User::query()->findOrFail($request->user_id);
        $email = $user->email;

        DB::transaction(function () use ($request, $user) {
            $request->forceFill(['status' => 'processing'])->save();

            /** @var PersonalDataContributor $contributor */
            foreach (app()->tagged('personal-data') as $contributor) {
                $contributor->anonymise($user->id);
            }
            $this->identity->anonymise($user->id);

            $request->forceFill(['status' => 'completed', 'completed_at' => now(), 'reason' => null])->save();
            $this->audit->record('user.anonymized', $user, [], null, 'system');
        });

        DataRequestUpdated::dispatch('deletion_completed', null, [], $email);
    }
}
