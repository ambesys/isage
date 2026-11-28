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

    public function request(User $user, ?string $reason): AccountDeletionRequest
    {
        if ($user->isStaff()) {
            throw ValidationException::withMessages(['password' => 'Staff accounts cannot be deleted while they hold staff roles. Ask a Super Administrator to remove your roles first.']);
        }

        if (AccountDeletionRequest::query()->where('user_id', $user->id)->where('status', 'cooling_off')->exists()) {
            throw ValidationException::withMessages(['password' => 'A deletion request is already scheduled.']);
        }

        $request = DB::transaction(function () use ($user, $reason) {
            $request = AccountDeletionRequest::query()->create([
                'user_id' => $user->id, 'reason' => $reason, 'status' => 'cooling_off',
                'scheduled_for' => now()->addDays((int) settings('privacy.deletion_cooling_off_days')),
            ]);
            $user->forceFill(['status' => AccountStatus::PendingDeletion])->save();
            $this->audit->record('user.deletion_requested', $user, ['scheduled_for' => $request->scheduled_for->toIso8601String()], $user->id);

            return $request;
        });

        DataRequestUpdated::dispatch('deletion_scheduled', $user, ['scheduled_for' => $request->scheduled_for->toDayDateTimeString()]);

        return $request;
    }

    public function cancel(User $user): void
    {
        $request = AccountDeletionRequest::query()->where('user_id', $user->id)->where('status', 'cooling_off')->first();
        abort_unless($request !== null, 404);

        DB::transaction(function () use ($user, $request) {
            $request->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
            if ($user->status === AccountStatus::PendingDeletion) {
                $user->forceFill(['status' => AccountStatus::Active])->save();
            }
            $this->audit->record('user.deletion_cancelled', $user, [], $user->id);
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
